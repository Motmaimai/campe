<?php

declare(strict_types=1);

namespace Tests\Feature\Invoice;

use App\Data\CartLine;
use App\Data\CheckoutDetails;
use App\Enums\Invoice\InvoiceType;
use App\Enums\Order\OrderType;
use App\Enums\Payment\PaymentMethod;
use App\Enums\Payment\PaymentPurpose;
use App\Enums\Reservation\StayChargeKind;
use App\Exceptions\Domain\PaymentException;
use App\Models\Invoice;
use App\Models\Reservation;
use App\Models\User;
use App\Services\Invoice\InvoicePdf;
use App\Services\Invoice\InvoiceService;
use App\Services\Order\OrderService;
use App\Services\Payment\PaymentService;
use App\Services\Reservation\ReservationService;
use App\Services\Stay\FolioService;
use App\Services\Stay\StayChargeService;
use App\Support\Money;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsCampeFixtures;
use Tests\TestCase;

final class InvoiceTest extends TestCase
{
    use BuildsCampeFixtures;
    use RefreshDatabase;

    private function inHouse(): Reservation
    {
        $branch = $this->branch();
        $reservation = $this->book($this->accommodationType($branch, units: 2), $this->stay(0, 2));
        app(ReservationService::class)->checkIn(User::factory()->staff($branch)->create(), $reservation);

        return $reservation->fresh();
    }

    public function test_checkout_invoice_lists_room_drinks_and_extras_with_live_totals(): void
    {
        $stay = $this->inHouse();
        $m = $this->menuProduct($stay->branch);
        app(OrderService::class)->place($stay->user, $stay->branch, [new CartLine('l', $m['product']->id, $m['small'], [$m['iced']], 2)],
            new CheckoutDetails('A', '0912345678', null, OrderType::Pickup, null, null, $stay->id), PaymentMethod::ChargeToStay, 'k');
        $admin = User::factory()->branchAdmin($stay->branch)->create();
        app(StayChargeService::class)->add($admin, $stay, StayChargeKind::Charge, 'Củi đốt lửa trại', 2, Money::of('50000'));
        app(StayChargeService::class)->add($admin, $stay, StayChargeKind::Discount, 'Khách quen', 1, Money::of('100000'));

        $invoice = app(InvoiceService::class)->current($stay->fresh(), $admin);

        $this->assertSame(InvoiceType::Checkout, $invoice->type);
        $this->assertMatchesRegularExpression('/^HD-\d{4}-00001$/', $invoice->code);
        $this->assertSame($admin->id, $invoice->issued_by);
        // 2 nights × 1.000.000 + 2 × 40.000 drinks + 100.000 firewood − 100.000 discount
        $this->assertSame('2080000.00', $invoice->total);
        $this->assertSame('100000.00', $invoice->surcharge_total);
        $this->assertSame('100000.00', $invoice->discount_total);
        $this->assertSame('2080000.00', $invoice->balance_due);
        $this->assertSame(['room', 'order', 'charge', 'discount'], array_values(array_unique(array_column($invoice->lines, 'group'))));

        // Unchanged figures reuse the same document; a payment issues a new version.
        $this->assertSame($invoice->id, app(InvoiceService::class)->current($stay->fresh())->id);
        app(PaymentService::class)->recordDeskPayment($admin, $stay->fresh(), Money::of('2080000'), PaymentMethod::PayAtBranch);
        $paid = app(InvoiceService::class)->current($stay->fresh());
        $this->assertNotSame($invoice->id, $paid->id);
        $this->assertTrue($paid->isPaid());
        $this->assertNull(app(InvoiceService::class)->paymentFor($paid));
    }

    public function test_unpaid_invoice_carries_a_vietqr_payment_for_the_balance(): void
    {
        $stay = $this->inHouse();
        $invoice = app(InvoiceService::class)->current($stay);

        $payment = app(InvoiceService::class)->paymentFor($invoice);
        $this->assertNotNull($payment);
        $this->assertSame(PaymentMethod::VietQr, $payment->method);
        $this->assertSame(PaymentPurpose::Balance, $payment->purpose);
        $this->assertSame('2000000.00', $payment->amount);
        $this->assertSame($payment->id, app(InvoiceService::class)->paymentFor($invoice)->id); // reused

        $data = app(InvoicePdf::class)->data($invoice);
        $this->assertStringStartsWith('data:image/png;base64,', $data['qr']['image']);
        $this->assertStringStartsWith('%PDF', app(InvoicePdf::class)->render($invoice));
    }

    public function test_customer_and_branch_staff_can_download_others_get_404(): void
    {
        $stay = $this->inHouse();

        $this->actingAs($stay->user)->get(route('invoices.show', ['stay', $stay->code]))
            ->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->actingAs(User::factory()->staff($stay->branch)->create())->get(route('invoices.show', ['stay', $stay->code, 'download' => 1]))
            ->assertOk()->assertHeader('Content-Disposition', 'attachment; filename="HoaDon-'.Invoice::query()->latest('id')->value('code').'.pdf"');

        $this->actingAs($this->customer())->get(route('invoices.show', ['stay', $stay->code]))->assertNotFound();
        $this->actingAs(User::factory()->staff($this->branch())->create())->get(route('invoices.show', ['stay', $stay->code]))->assertNotFound();
        auth()->logout();
        $this->get(route('invoices.show', ['stay', $stay->code]))->assertRedirect(route('login'));
    }

    public function test_order_invoice_and_charge_to_stay_note(): void
    {
        $stay = $this->inHouse();
        $m = $this->menuProduct($stay->branch);
        $order = app(OrderService::class)->place($stay->user, $stay->branch, [new CartLine('l', $m['product']->id, $m['large'], [$m['iced'], $m['shot']], 1)],
            new CheckoutDetails('A', '0912345678', null, OrderType::Pickup, null, null, $stay->id), PaymentMethod::ChargeToStay, 'k2');

        $invoice = app(InvoiceService::class)->current($order);
        $this->assertSame(InvoiceType::Order, $invoice->type);
        $this->assertSame('60000.00', $invoice->total);
        $this->assertStringContainsString($stay->code, (string) $invoice->payment_methods);
        $this->assertNull(app(InvoiceService::class)->paymentFor($invoice)); // settled with the stay

        $this->actingAs($stay->user)->get(route('invoices.show', ['order', $order->code]))->assertOk();
    }

    public function test_stay_charges_need_reservation_management_and_can_be_voided(): void
    {
        $stay = $this->inHouse();
        $service = app(StayChargeService::class);

        try {
            $service->add(User::factory()->staff($stay->branch)->create(), $stay, StayChargeKind::Charge, 'X', 1, Money::of('10000'));
            $this->fail('Staff cannot add charges.');
        } catch (AuthorizationException) {
        }

        try {
            $service->add(User::factory()->branchAdmin()->create(), $stay, StayChargeKind::Charge, 'X', 1, Money::of('10000'));
            $this->fail('Other branch cannot add charges.');
        } catch (AuthorizationException) {
        }

        $admin = User::factory()->branchAdmin($stay->branch)->create();
        try {
            $service->add($admin, $stay, StayChargeKind::Discount, 'Too much', 1, Money::of('9000000'));
            $this->fail('Discount larger than the stay.');
        } catch (PaymentException) {
        }

        $charge = $service->add($admin, $stay, StayChargeKind::Charge, 'Trả phòng muộn', 1, Money::of('200000'));
        $this->assertSame('2200000.00', app(FolioService::class)->for($stay->fresh())->total->toDecimal());

        $service->void($admin, $charge, 'Nhầm');
        $this->assertSame('2000000.00', app(FolioService::class)->for($stay->fresh())->total->toDecimal());
        $this->assertDatabaseHas('audit_logs', ['action' => 'stay_charge.voided']);
    }
}
