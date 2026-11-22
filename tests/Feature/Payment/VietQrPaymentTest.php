<?php

declare(strict_types=1);

namespace Tests\Feature\Payment;

use App\Data\CartLine;
use App\Data\CheckoutDetails;
use App\Enums\Order\OrderStatus;
use App\Enums\Order\OrderType;
use App\Enums\Payment\PaymentMethod;
use App\Enums\Payment\PaymentStatus;
use App\Enums\Payment\SepayEventResult;
use App\Enums\Reservation\ReservationStatus;
use App\Filament\Pages\SepayTransactions;
use App\Models\AuditLog;
use App\Models\Payment;
use App\Models\PaymentEvent;
use App\Models\User;
use App\Services\Order\OrderService;
use App\Services\Payment\PaymentService;
use App\Services\Payment\PaymentSettingsService;
use App\Support\VietQr;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\BuildsCampeFixtures;
use Tests\TestCase;

final class VietQrPaymentTest extends TestCase
{
    use BuildsCampeFixtures;
    use RefreshDatabase;

    private int $sepayId = 1000;

    /** @param array<string, mixed> $overrides */
    private function sepay(Payment $payment, array $overrides = [], string $token = 'testing-sepay-token'): TestResponse
    {
        $body = json_encode(array_merge([
            'id' => ++$this->sepayId,
            'gateway' => 'Vietcombank',
            'transactionDate' => '2026-11-12 10:15:00',
            'accountNumber' => '0123456789',
            'subAccount' => null,
            'code' => null,
            // Banks prepend/append their own text to the transfer content.
            'content' => 'MBVCB.5512.'.$payment->reference.'.CT tu 0987654321',
            'transferType' => 'in',
            'description' => 'BankAPINotify',
            'transferAmount' => (int) $payment->amountMoney()->toDecimal(),
            'referenceCode' => 'FT'.Str::upper(Str::random(10)),
            'accumulated' => 0,
        ], $overrides), JSON_THROW_ON_ERROR);

        return $this->call('POST', route('payments.webhook', 'vietqr'), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_AUTHORIZATION' => 'Apikey '.$token,
        ], $body);
    }

    /** Remove the SePay key in the admin settings: transfers are then confirmed by staff. */
    private function withoutSePay(): void
    {
        $current = app(PaymentSettingsService::class)->vietQr();
        app(PaymentSettingsService::class)->updateVietQr(User::factory()->superAdmin()->create(), [
            'enabled' => true,
            'bank_bin' => $current['bank_bin'],
            'account_number' => $current['account_number'],
            'account_name' => $current['account_name'],
            'clear_token' => true,
        ]);
        $this->app->forgetScopedInstances();
    }

    private function vietQrReservation(): Payment
    {
        return $this->book($this->accommodationType(price: '850000.00'), $this->stay(10, 2), method: PaymentMethod::VietQr)->payments()->sole();
    }

    public function test_reservation_holds_inventory_and_shows_a_scannable_qr(): void
    {
        $payment = $this->vietQrReservation();
        $reservation = $payment->payable;

        $this->assertSame(ReservationStatus::PendingPayment, $reservation->status);
        $this->assertSame('vietqr', $payment->gateway);
        $this->assertEqualsWithDelta(30, now()->diffInMinutes($reservation->hold_expires_at), 1);

        $instruction = app(PaymentService::class)->instructionFor($payment);

        $this->assertTrue($instruction->confirmsAutomatically);
        $this->assertSame(VietQr::payload('970436', '0123456789', 1700000, $payment->reference), $instruction->qrPayload);
        $this->assertSame('Vietcombank', $instruction->details['Bank']);
        $this->assertSame($payment->reference, $instruction->details['Transfer content']);
    }

    public function test_sepay_webhook_confirms_the_reservation(): void
    {
        $payment = $this->vietQrReservation();

        $this->sepay($payment)->assertOk();

        $this->assertSame(PaymentStatus::Succeeded, $payment->fresh()->status);
        $this->assertStringStartsWith('sepay:FT', $payment->fresh()->provider_reference);
        $this->assertSame(ReservationStatus::Confirmed, $payment->payable->fresh()->status);
    }

    public function test_reference_is_matched_case_insensitively(): void
    {
        $payment = $this->vietQrReservation();

        $this->sepay($payment, ['content' => 'thanh toan '.strtolower($payment->reference)])->assertOk();

        $this->assertSame(PaymentStatus::Succeeded, $payment->fresh()->status);
    }

    public function test_wrong_or_missing_api_key_is_rejected(): void
    {
        $payment = $this->vietQrReservation();

        $this->sepay($payment, token: 'wrong-token')->assertStatus(400);
        $this->call('POST', route('payments.webhook', 'vietqr'), [], [], [], ['CONTENT_TYPE' => 'application/json'], '{"id":1}')->assertStatus(400);

        $this->assertSame(PaymentStatus::Pending, $payment->fresh()->status);
        $this->assertSame(0, PaymentEvent::query()->count());
    }

    public function test_duplicate_delivery_is_processed_once(): void
    {
        $payment = $this->vietQrReservation();
        $this->sepayId = 77;
        $this->sepay($payment)->assertOk();
        $this->sepayId = 77;
        $this->sepay($payment)->assertOk();

        $this->assertSame(1, PaymentEvent::query()->where('event_id', 'sepay:78')->count());
        $this->assertSame(PaymentStatus::Succeeded, $payment->fresh()->status);
    }

    public function test_underpayment_is_recorded_but_does_not_confirm(): void
    {
        $payment = $this->vietQrReservation();

        $this->sepay($payment, ['transferAmount' => 1000])->assertOk();

        $this->assertSame(PaymentStatus::Pending, $payment->fresh()->status);
        $this->assertSame(ReservationStatus::PendingPayment, $payment->payable->fresh()->status);
        $this->assertTrue(AuditLog::query()->where('action', 'payment.amount_mismatch')->exists());
        $this->assertSame(SepayEventResult::AmountMismatch, PaymentEvent::query()->sole()->sepay_result);
    }

    public function test_sepay_report_shows_unassigned_events_only_to_super_admin_and_scopes_staff_by_branch(): void
    {
        $payment = $this->vietQrReservation();
        $other = $this->vietQrReservation();
        $this->sepay($payment, ['referenceCode' => 'BRANCH-A-REF'])->assertOk();
        $this->sepay($other, ['referenceCode' => 'BRANCH-B-REF'])->assertOk();
        $this->sepay($payment, ['content' => 'CPAYZZZZZZZZZZ', 'referenceCode' => 'UNASSIGNED-REF', 'transferAmount' => 7000])->assertOk();
        $this->assertSame(2, PaymentEvent::query()->where('sepay_result', SepayEventResult::Matched)->count());

        $branch = $payment->branch;
        $this->actingAs(User::factory()->staff($branch)->create())
            ->get(route('staff.sepay', ['q' => $payment->reference]))->assertOk()
            ->assertSee('BRANCH-A-REF')->assertDontSee('BRANCH-B-REF')->assertDontSee('UNASSIGNED-REF')
            ->assertDontSee('0123456789');
        $this->get(route('staff.sepay'))->assertOk()->assertDontSee('BRANCH-B-REF')->assertDontSee('UNASSIGNED-REF');

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs(User::factory()->branchAdmin($branch)->create())->get(SepayTransactions::getUrl())
            ->assertOk()->assertSee('BRANCH-A-REF')->assertDontSee('BRANCH-B-REF')->assertDontSee('UNASSIGNED-REF');
        $this->actingAs(User::factory()->superAdmin()->create())->get(SepayTransactions::getUrl())
            ->assertOk()->assertSee('UNASSIGNED-REF')->assertSee('BRANCH-A-REF')->assertSee('BRANCH-B-REF')
            ->assertSee('3.407.000 ₫')->assertSee('3.400.000 ₫');
        $this->actingAs($this->customer())->get(route('staff.sepay'))->assertForbidden();
    }

    public function test_outgoing_and_unrelated_transfers_are_acknowledged_and_ignored(): void
    {
        $payment = $this->vietQrReservation();

        $this->sepay($payment, ['transferType' => 'out'])->assertOk();
        $this->sepay($payment, ['content' => 'Chuyen tien an trua'])->assertOk();
        $this->sepay($payment, ['content' => 'CPAYZZZZZZZZZZ'])->assertOk(); // unknown reference

        $this->assertSame(PaymentStatus::Pending, $payment->fresh()->status);
        $this->assertSame(3, PaymentEvent::query()->count());
    }

    public function test_a_second_transfer_for_a_paid_reference_is_flagged_for_review(): void
    {
        $payment = $this->vietQrReservation();

        $this->sepay($payment)->assertOk();
        $this->sepay($payment)->assertOk();

        $this->assertTrue(AuditLog::query()->where('action', 'payment.duplicate_capture_requires_review')->exists());
    }

    public function test_reference_of_another_gateway_is_not_confirmed_by_sepay(): void
    {
        $bankTransfer = $this->book($this->accommodationType(), $this->stay(10, 1), method: PaymentMethod::BankTransfer)->payments()->sole();

        $this->sepay($bankTransfer)->assertOk();

        $this->assertSame(PaymentStatus::Pending, $bankTransfer->fresh()->status);
    }

    public function test_branch_admin_can_record_a_vietqr_transfer_but_not_other_branches(): void
    {
        $payment = $this->vietQrReservation();
        $branch = $payment->payable->branch;

        try {
            app(PaymentService::class)->recordOfflinePayment(User::factory()->branchAdmin()->create(), $payment);
            $this->fail('An admin of another branch must not record this payment.');
        } catch (AuthorizationException) {
        }

        app(PaymentService::class)->recordOfflinePayment(User::factory()->branchAdmin($branch)->create(), $payment);

        $this->assertSame(ReservationStatus::Confirmed, $payment->payable->fresh()->status);
    }

    public function test_vietqr_drink_order_awaits_payment_then_goes_to_the_queue(): void
    {
        $branch = $this->branch();
        $m = $this->menuProduct($branch);
        $order = app(OrderService::class)->place(
            $this->customer(),
            $branch,
            [new CartLine('l1', $m['product']->id, $m['small'], [$m['iced']], 2)],
            new CheckoutDetails('Minh Tran', '0987654321', null, OrderType::Pickup),
            PaymentMethod::VietQr,
            'vietqr-order',
        );

        $this->assertSame(OrderStatus::AwaitingPayment, $order->status);
        $this->assertNotNull($order->payment_due_by);

        $this->sepay($order->payments()->sole())->assertOk();

        $this->assertSame(OrderStatus::Pending, $order->fresh()->status);
    }

    public function test_without_sepay_vietqr_orders_wait_for_a_branch_admin_to_confirm(): void
    {
        $this->withoutSePay();

        $this->assertContains(PaymentMethod::VietQr, app(OrderService::class)->availableMethods());

        $branch = $this->branch();
        $m = $this->menuProduct($branch);
        $order = app(OrderService::class)->place(
            $this->customer(),
            $branch,
            [new CartLine('l1', $m['product']->id, $m['small'], [$m['iced']], 1)],
            new CheckoutDetails('Minh Tran', '0987654321', null, OrderType::Pickup),
            PaymentMethod::VietQr,
            'manual',
        );

        $this->assertSame(OrderStatus::AwaitingPayment, $order->status);
        $this->assertEqualsWithDelta(30, now()->diffInMinutes($order->payment_due_by), 1);
        $this->assertFalse(app(PaymentService::class)->instructionFor($order->payments()->sole())->confirmsAutomatically);

        // Webhooks are refused while no SePay key is configured.
        $this->sepay($order->payments()->sole())->assertStatus(400);

        app(PaymentService::class)->recordOfflinePayment(User::factory()->branchAdmin($branch)->create(), $order->payments()->sole());

        $this->assertSame(OrderStatus::Pending, $order->fresh()->status);
    }

    public function test_without_sepay_a_vietqr_booking_is_held_for_manual_reconciliation(): void
    {
        $this->withoutSePay();

        $reservation = $this->book($this->accommodationType(), $this->stay(10, 1), method: PaymentMethod::VietQr);

        $this->assertEqualsWithDelta(720, now()->diffInMinutes($reservation->hold_expires_at), 1);
    }

    public function test_reservation_page_renders_the_qr_for_the_owner_only(): void
    {
        $payment = $this->vietQrReservation();
        $reservation = $payment->payable;

        $this->actingAs($reservation->user)->get(route('reservations.show', $reservation))
            ->assertOk()
            ->assertSee('vietqr-code', false)
            ->assertSee($payment->reference);

        $this->actingAs($this->customer())->get(route('reservations.show', $reservation))->assertNotFound();
    }
}
