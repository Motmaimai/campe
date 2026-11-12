<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Enums\Email\EmailStatus;
use App\Models\TelegramMessage;
use App\Services\Notification\TelegramService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

final class SendTelegramMessage implements ShouldQueue
{
    use Queueable;

    public int $tries = 4;

    /** @var list<int> */
    public array $backoff = [30, 120, 600];

    public function __construct(public readonly int $messageId) {}

    public function handle(TelegramService $telegram): void
    {
        $message = TelegramMessage::query()->with('channel')->find($this->messageId);

        if ($message === null || $message->status !== EmailStatus::Queued || ! $message->channel?->is_enabled) {
            return;
        }

        $telegram->deliver($message);
    }

    public function failed(?Throwable $e): void
    {
        $message = TelegramMessage::query()->with('channel')->find($this->messageId);

        if ($message !== null) {
            app(TelegramService::class)->markFailed($message, $e?->getMessage() ?? 'Không rõ lỗi');
        }
    }
}
