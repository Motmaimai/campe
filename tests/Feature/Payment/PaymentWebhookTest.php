<?php

declare(strict_types=1);

namespace Tests\Feature\Payment;

use App\Data\CartLine;
use App\Data\CheckoutDetails;
use App\Enums\Order\OrderStatus;
use App\Enums\Order\OrderType;
use App\Enums\Payment\PaymentMethod;
use App\Enums\Payment\PaymentStatus;
use App\Models\AuditLog;
use App\Models\Order;
use App\Models\PaymentEvent;
use App\Services\Order\OrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsCampeFixtures;
use Tests\Concerns\SendsSandboxWebhooks;
use Tests\TestCase;

final class PaymentWebhookTest extends TestCase
{
    use BuildsCampeFixtures;
    use RefreshDatabase;
    use SendsSandboxWebhooks;

    private function onlineOrder(): Order
    {
        $branch = $this->branch();
        $m = $this->menuProduct($branch);

        return app(OrderService::class)->place(
            $this->customer(),
            $branch,
            [new CartLine('l1', $m['product']->id, $m['small'], [$m['iced']], 2)],
            new CheckoutDetails('Minh', '0987654321', null, OrderType::Pickup),
            PaymentMethod::Online,
            'key',
        );
    }

    public function test_valid_signed_webhook_marks_payment_succeeded_and_releases_the_order(): void
    {
        $order = $this->onlineOrder();
        $payment = $order->payments()->sole();

        $this->sandboxWebhook($payment)->assertOk()->assertJson(['received' => true]);

        $this->assertSame(PaymentStatus::Succeeded, $payment->fresh()->status);
        $this->assertNotNull($payment->fresh()->provider_reference);
        $this->assertSame(OrderStatus::Pending, $order->fresh()->status);
    }

    public function test_invalid_signature_is_rejected_without_side_effects(): void
    {
        $payment = $this->onlineOrder()->payments()->sole();

        $this->sandboxWebhook($payment, signature: 't='.time().',v1='.str_repeat('a', 64))->assertStatus(400);
        $this->sandboxWebhook($payment, signature: 'garbage')->assertStatus(400);

        $this->assertSame(PaymentStatus::Pending, $payment->fresh()->status);
        $this->assertSame(0, PaymentEvent::query()->count());
    }

    public function test_replayed_old_signature_is_rejected(): void
    {
        $payment = $this->onlineOrder()->payments()->sole();
        $body = '{}';
        $old = time() - 3600;

        $this->sandboxWebhook($payment, signature: 't='.$old.',v1='.hash_hmac('sha256', $old.'.'.$body, 'testing-sandbox-secret'))->assertStatus(400);

        $this->assertSame(PaymentStatus::Pending, $payment->fresh()->status);
    }

    public function test_duplicate_event_is_processed_once(): void
    {
        $order = $this->onlineOrder();
        $payment = $order->payments()->sole();

        $this->sandboxWebhook($payment, eventId: 'evt_dup')->assertOk();
        $this->sandboxWebhook($payment, eventId: 'evt_dup')->assertOk();

        $this->assertSame(1, PaymentEvent::query()->where('event_id', 'evt_dup')->count());
        $this->assertSame(OrderStatus::Pending, $order->fresh()->status);
    }

    public function test_second_success_event_for_same_payment_is_idempotent(): void
    {
        $order = $this->onlineOrder();
        $payment = $order->payments()->sole();

        $this->sandboxWebhook($payment)->assertOk();
        $this->sandboxWebhook($payment)->assertOk();

        $this->assertSame(PaymentStatus::Succeeded, $payment->fresh()->status);
        $this->assertSame(OrderStatus::Pending, $order->fresh()->status);
    }

    public function test_amount_mismatch_never_fulfils(): void
    {
        $order = $this->onlineOrder();
        $payment = $order->payments()->sole();

        $this->sandboxWebhook($payment, overrides: ['amount' => '1000.00'])->assertOk();

        $this->assertSame(PaymentStatus::Pending, $payment->fresh()->status);
        $this->assertSame(OrderStatus::AwaitingPayment, $order->fresh()->status);
        $this->assertTrue(AuditLog::query()->where('action', 'payment.amount_mismatch')->exists());
    }

    public function test_failed_payment_event(): void
    {
        $order = $this->onlineOrder();
        $payment = $order->payments()->sole();

        $this->sandboxWebhook($payment, 'payment.failed', ['failure_reason' => 'Insufficient funds'])->assertOk();

        $this->assertSame(PaymentStatus::Failed, $payment->fresh()->status);
        $this->assertSame('Insufficient funds', $payment->fresh()->failure_reason);
        $this->assertSame(OrderStatus::AwaitingPayment, $order->fresh()->status);
    }

    public function test_offline_gateway_does_not_accept_webhooks(): void
    {
        $this->postJson(route('payments.webhook', 'offline'), [])->assertStatus(400);
        $this->postJson(route('payments.webhook', 'nonexistent'), [])->assertStatus(400);
    }

    public function test_sandbox_gateway_refuses_to_run_in_production(): void
    {
        $payment = $this->onlineOrder()->payments()->sole();
        $body = json_encode(['id' => 'evt_prod', 'type' => 'payment.succeeded', 'data' => ['reference' => $payment->reference, 'amount' => $payment->amount]]);
        $signature = 't='.time().',v1='.hash_hmac('sha256', time().'.'.$body, 'testing-sandbox-secret');

        $this->app['env'] = 'production';

        $this->call('POST', route('payments.webhook', 'sandbox'), [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_CAMPE_SIGNATURE' => $signature], $body)
            ->assertStatus(400);

        $this->assertSame(PaymentStatus::Pending, $payment->fresh()->status);
    }
}
