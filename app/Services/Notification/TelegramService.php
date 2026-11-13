<?php

declare(strict_types=1);

namespace App\Services\Notification;

use App\Enums\Email\EmailStatus;
use App\Enums\Notification\ActivityEvent;
use App\Enums\User\Permission;
use App\Events\ActivityOccurred;
use App\Exceptions\Domain\InvalidConfiguration;
use App\Jobs\SendTelegramMessage;
use App\Models\Branch;
use App\Models\TelegramChannel;
use App\Models\TelegramMessage;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Staff notifications on Telegram. Channels (bot + chat) are stored in the
 * database with an encrypted token; each activity creates one message row per
 * subscribed channel (unique dedupe key) delivered by a retrying job.
 * The token never appears in logs, errors or the admin UI.
 */
final class TelegramService
{
    private const API = 'https://api.telegram.org';

    public function __construct(
        private readonly TelegramFormatter $formatter,
        private readonly AuditLogger $audit,
    ) {}

    public function queueFor(ActivityOccurred $activity): int
    {
        if (! in_array($activity->event, ActivityEvent::staffEvents(), true)) {
            return 0;
        }

        $branchId = $this->branchIdOf($activity);
        $channels = TelegramChannel::query()->where('is_enabled', true)
            ->where(fn ($q) => $q->whereNull('branch_id')->orWhere('branch_id', $branchId))
            ->get()
            ->filter(fn (TelegramChannel $c) => $c->listensTo($activity->event));

        $queued = 0;
        foreach ($channels as $channel) {
            try {
                $message = new TelegramMessage;
                $message->forceFill([
                    'telegram_channel_id' => $channel->id,
                    'event' => $activity->event->value,
                    'dedupe_key' => $channel->id.':'.$activity->dedupeKey(),
                    'subject_type' => $activity->subject->getMorphClass(),
                    'subject_id' => $activity->subject->getKey(),
                    'branch_id' => $branchId,
                    'text' => $this->formatter->format($activity->event, $activity->subject),
                    'status' => EmailStatus::Queued,
                ])->save();
            } catch (UniqueConstraintViolationException) {
                continue;
            }

            SendTelegramMessage::dispatch($message->id)->afterCommit();
            $queued++;
        }

        return $queued;
    }

    /** Job body. Throws (with a token-free message) so the queue retries. */
    public function deliver(TelegramMessage $message): void
    {
        $channel = $message->channel;
        $message->forceFill(['attempts' => $message->attempts + 1])->save();

        $result = $this->call($channel, 'sendMessage', [
            'chat_id' => $channel->chat_id,
            'text' => $message->text,
            'parse_mode' => 'HTML',
            'disable_web_page_preview' => true,
        ]);

        $message->forceFill([
            'status' => EmailStatus::Sent,
            'sent_at' => now(),
            'error' => null,
            'telegram_message_id' => isset($result['message_id']) ? (string) $result['message_id'] : null,
        ])->save();
    }

    public function markFailed(TelegramMessage $message, string $error): void
    {
        $message->forceFill(['status' => EmailStatus::Failed, 'error' => mb_substr($this->scrub($message->channel, $error), 0, 500)])->save();
    }

    /**
     * @param  array{name: string, bot_token?: ?string, chat_id: string, branch_id?: ?int, events: list<string>, is_enabled: bool}  $data
     *                                                                                                                                     An empty bot_token keeps the stored one.
     */
    public function save(User $actor, ?TelegramChannel $channel, array $data): TelegramChannel
    {
        $this->authorize($actor);

        $token = trim((string) ($data['bot_token'] ?? ''));
        if ($token !== '' && ! preg_match('/^\d{5,15}:[A-Za-z0-9_-]{30,64}$/', $token)) {
            throw new InvalidConfiguration('Bot Token không đúng định dạng (ví dụ 123456789:AA…).');
        }

        if ($channel === null && $token === '') {
            throw new InvalidConfiguration('Vui lòng nhập Bot Token.');
        }

        $chatId = trim($data['chat_id']);
        if (! preg_match('/^(-?\d{3,20}|@[A-Za-z0-9_]{5,32})$/', $chatId)) {
            throw new InvalidConfiguration('Chat ID là số (nhóm bắt đầu bằng -100…) hoặc @tên_kênh.');
        }

        $allowed = array_map(fn (ActivityEvent $e) => $e->value, ActivityEvent::staffEvents());
        $events = array_values(array_intersect($allowed, $data['events']));
        if ($events === []) {
            throw new InvalidConfiguration('Chọn ít nhất một sự kiện nhận thông báo.');
        }

        $branchId = $data['branch_id'] ?? null;
        if ($branchId !== null && ! Branch::query()->whereKey($branchId)->exists()) {
            throw new InvalidConfiguration('Chi nhánh không tồn tại.');
        }

        return DB::transaction(function () use ($actor, $channel, $data, $token, $chatId, $events, $branchId): TelegramChannel {
            $channel ??= new TelegramChannel;
            $tokenChanged = $token !== '' && $token !== $channel->bot_token;

            $channel->forceFill([
                'name' => trim($data['name']),
                'chat_id' => $chatId,
                'branch_id' => $branchId,
                'events' => $events,
                'is_enabled' => (bool) $data['is_enabled'],
                'updated_by' => $actor->id,
                ...($tokenChanged ? ['bot_token' => $token, 'bot_username' => null, 'last_status' => null, 'last_error' => null] : []),
            ])->save();

            $this->audit->log('telegram_channel.saved', $channel, [
                'name' => $channel->name, 'branch_id' => $branchId, 'events' => $events, 'token_changed' => $tokenChanged,
            ], $actor);

            return $channel;
        });
    }

    /** getMe: confirms the token works and records the bot's username. */
    public function testConnection(User $actor, TelegramChannel $channel): string
    {
        $this->authorize($actor);

        try {
            $me = $this->call($channel, 'getMe');
            $channel->forceFill(['bot_username' => $me['username'] ?? null, 'last_checked_at' => now(), 'last_status' => 'ok', 'last_error' => null])->save();

            return '@'.($me['username'] ?? '?');
        } catch (RuntimeException $e) {
            $channel->forceFill(['last_checked_at' => now(), 'last_status' => 'error', 'last_error' => mb_substr($e->getMessage(), 0, 255)])->save();

            throw new InvalidConfiguration('Không kết nối được: '.$e->getMessage());
        }
    }

    public function sendTest(User $actor, TelegramChannel $channel): TelegramMessage
    {
        $this->authorize($actor);

        $message = new TelegramMessage;
        $message->forceFill([
            'telegram_channel_id' => $channel->id,
            'event' => 'test',
            'branch_id' => $channel->branch_id,
            'text' => "<b>🧪 CAMPE – TIN NHẮN THỬ</b>\n\nKênh <b>".e($channel->name).'</b> đã kết nối thành công. Thời gian: '.now(config('campe.display_timezone'))->format('H:i d/m/Y'),
            'status' => EmailStatus::Queued,
        ])->save();

        SendTelegramMessage::dispatch($message->id);

        return $message;
    }

    public function retry(User $actor, TelegramMessage $message): void
    {
        $this->authorize($actor);

        if ($message->status === EmailStatus::Sent) {
            return;
        }

        $message->forceFill(['status' => EmailStatus::Queued, 'error' => null])->save();
        SendTelegramMessage::dispatch($message->id);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function call(TelegramChannel $channel, string $method, array $payload = []): array
    {
        try {
            $response = Http::asJson()->acceptJson()->timeout(10)
                ->post(self::API.'/bot'.$channel->bot_token.'/'.$method, $payload);
        } catch (ConnectionException) {
            throw new RuntimeException('Không kết nối được tới Telegram (mạng hoặc tường lửa).');
        }

        $body = (array) $response->json();

        if (! $response->successful() || ($body['ok'] ?? false) !== true) {
            $description = (string) ($body['description'] ?? 'HTTP '.$response->status());

            throw new RuntimeException('Telegram từ chối: '.$this->scrub($channel, $description));
        }

        return (array) ($body['result'] ?? []);
    }

    private function scrub(?TelegramChannel $channel, string $text): string
    {
        $token = (string) $channel?->bot_token;

        return $token === '' ? $text : str_replace($token, '[token]', $text);
    }

    private function branchIdOf(ActivityOccurred $activity): ?int
    {
        $subject = $activity->subject;

        return $subject->getAttribute('branch_id');
    }

    private function authorize(User $actor): void
    {
        if (! $actor->hasPermission(Permission::SettingsManage)) {
            throw new AuthorizationException('Chỉ Quản trị hệ thống mới cấu hình Telegram.');
        }
    }
}
