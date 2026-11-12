<?php

declare(strict_types=1);

namespace Tests\Feature\Notification;

use App\Data\CartLine;
use App\Data\CheckoutDetails;
use App\Enums\Email\EmailStatus;
use App\Enums\Notification\ActivityEvent;
use App\Enums\Order\OrderType;
use App\Enums\Payment\PaymentMethod;
use App\Events\ActivityOccurred;
use App\Exceptions\Domain\InvalidConfiguration;
use App\Jobs\SendTelegramMessage;
use App\Models\TelegramChannel;
use App\Models\TelegramMessage;
use App\Models\User;
use App\Services\Notification\TelegramService;
use App\Services\Order\OrderService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\BuildsCampeFixtures;
use Tests\TestCase;

final class TelegramTest extends TestCase
{
    use BuildsCampeFixtures;
    use RefreshDatabase;

    private const TOKEN = '123456789:AAHdqTcvCH1vGWJxfSeofSAs0K5PALDsawQ';

    /** @param list<ActivityEvent> $events */
    private function channel(?int $branchId = null, array $events = [ActivityEvent::ReservationCreated, ActivityEvent::OrderCreated]): TelegramChannel
    {
        return app(TelegramService::class)->save(User::factory()->superAdmin()->create(), null, [
            'name' => 'Lễ tân', 'bot_token' => self::TOKEN, 'chat_id' => '-1001234567890',
            'branch_id' => $branchId, 'events' => array_map(fn ($e) => $e->value, $events), 'is_enabled' => true,
        ]);
    }

    public function test_token_is_encrypted_and_masked(): void
    {
        $channel = $this->channel();

        $raw = (string) DB::table('telegram_channels')->value('bot_token');
        $this->assertStringNotContainsString('AAHdq', $raw);
        $this->assertSame(self::TOKEN, $channel->fresh()->bot_token);
        $this->assertSame('1234…sawQ', $channel->maskedToken());
        $this->assertArrayNotHasKey('bot_token', $channel->toArray());
    }

    public function test_new_booking_is_announced_to_matching_channels_only(): void
    {
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 77]])]);
        $branch = $this->branch();
        $this->channel($branch->id);                                       // this branch
        $this->channel();                                                  // every branch
        $this->channel($this->branch()->id);                               // other branch
        $this->channel($branch->id, [ActivityEvent::OrderCreated]);        // not subscribed

        $reservation = $this->book($this->accommodationType($branch, price: '1500000.00'), $this->stay(3, 1));

        $messages = TelegramMessage::query()->where('event', ActivityEvent::ReservationCreated->value)->get();
        $this->assertCount(2, $messages);
        $this->assertTrue($messages->every(fn ($m) => $m->status === EmailStatus::Sent && $m->telegram_message_id === '77'));

        $text = $messages->first()->text;
        $this->assertStringContainsString('CAMPE – CÓ ĐẶT CHỖ MỚI', $text);
        $this->assertStringContainsString($reservation->code, $text);
        $this->assertStringContainsString('1.500.000 ₫', $text);
        $this->assertStringContainsString('0912***678', $text);          // phone masked
        $this->assertStringNotContainsString($reservation->guest_email, $text);

        Http::assertSent(fn (Request $r) => str_contains($r->url(), '/sendMessage') && $r['chat_id'] === '-1001234567890' && $r['parse_mode'] === 'HTML');
    }

    public function test_charge_to_stay_order_reaches_the_order_channel_once(): void
    {
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 1]])]);
        $branch = $this->branch();
        $this->channel($branch->id, [ActivityEvent::OrderCreated]);
        $m = $this->menuProduct($branch);

        $order = app(OrderService::class)->place($this->customer(), $branch, [new CartLine('l', $m['product']->id, $m['small'], [$m['iced']], 2)],
            new CheckoutDetails('Lan', '0912345678', null, OrderType::Pickup), PaymentMethod::PayAtBranch, 'o1');
        ActivityOccurred::dispatch(ActivityEvent::OrderCreated, $order); // duplicate delivery

        $this->assertSame(1, TelegramMessage::query()->where('subject_id', $order->id)->count());
        $this->assertStringContainsString('CÓ ĐƠN HÀNG MỚI', TelegramMessage::query()->sole()->text);
    }

    public function test_failed_message_keeps_a_scrubbed_error_and_can_be_retried(): void
    {
        $down = true;
        Http::fake(function () use (&$down) {
            return $down
                ? Http::response(['ok' => false, 'description' => 'Forbidden: bot was kicked '.self::TOKEN], 403)
                : Http::response(['ok' => true, 'result' => ['message_id' => 9]]);
        });
        $channel = $this->channel();
        $super = User::factory()->superAdmin()->create();

        try {
            app(TelegramService::class)->sendTest($super, $channel);
            $this->fail('The sync queue surfaces the API error.');
        } catch (\RuntimeException $e) {
            $this->assertStringNotContainsString('AAHdq', $e->getMessage()); // even the exception is token-free
        }
        $message = TelegramMessage::query()->sole();
        // After the last try the job records the failure.
        (new SendTelegramMessage($message->id))->failed(new \RuntimeException('Telegram từ chối: Forbidden: bot was kicked '.self::TOKEN));

        $message->refresh();
        $this->assertSame(EmailStatus::Failed, $message->status);
        $this->assertStringContainsString('[token]', (string) $message->error);
        $this->assertStringNotContainsString('AAHdq', (string) $message->error);

        $down = false;
        app(TelegramService::class)->retry($super, $message);
        $this->assertSame(EmailStatus::Sent, $message->fresh()->status);
    }

    public function test_connection_check_records_the_bot_username(): void
    {
        Http::fake(['api.telegram.org/*/getMe' => Http::response(['ok' => true, 'result' => ['username' => 'campe_dalat_bot']])]);
        $channel = $this->channel();

        $this->assertSame('@campe_dalat_bot', app(TelegramService::class)->testConnection(User::factory()->superAdmin()->create(), $channel));
        $this->assertSame('ok', $channel->fresh()->last_status);
    }

    public function test_validation_and_permissions(): void
    {
        $service = app(TelegramService::class);

        try {
            $service->save(User::factory()->branchAdmin($this->branch())->create(), null, ['name' => 'x', 'bot_token' => self::TOKEN, 'chat_id' => '-100123', 'events' => ['order.created'], 'is_enabled' => true]);
            $this->fail('Only Super Admins configure Telegram.');
        } catch (AuthorizationException) {
        }

        $this->expectException(InvalidConfiguration::class);
        $service->save(User::factory()->superAdmin()->create(), null, ['name' => 'x', 'bot_token' => 'not-a-token', 'chat_id' => '-100123', 'events' => ['order.created'], 'is_enabled' => true]);
    }

    public function test_admin_pages(): void
    {
        $this->channel();
        $this->actingAs(User::factory()->superAdmin()->create())->get('/admin/telegram-channels')->assertOk()->assertSee('Lễ tân')->assertDontSee(self::TOKEN);
        $this->actingAs(User::factory()->branchAdmin($this->branch())->create())->get('/admin/telegram-channels')->assertForbidden();
    }
}
