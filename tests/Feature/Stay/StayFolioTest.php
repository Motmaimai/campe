<?php

declare(strict_types=1);

namespace Tests\Feature\Stay;

use App\Data\CartLine;
use App\Data\CheckInDetails;
use App\Data\CheckoutDetails;
use App\Enums\Order\OrderStatus;
use App\Enums\Order\OrderType;
use App\Enums\Payment\BalanceStatus;
use App\Enums\Payment\PaymentMethod;
use App\Enums\Payment\PaymentPurpose;
use App\Enums\Payment\PaymentStatus;
use App\Enums\Reservation\ReservationStatus;
use App\Enums\Reservation\StayPhase;
use App\Exceptions\Domain\DomainException;
use App\Exceptions\Domain\InvalidStateTransition;
use App\Exceptions\Domain\PaymentException;
use App\Models\Order;
use App\Models\Reservation;
use App\Models\User;
use App\Services\Order\OrderService;
use App\Services\Payment\PaymentService;
use App\Services\Payment\PaymentSettingsService;
use App\Services\Reservation\ReservationService;
use App\Services\Stay\FolioService;
use App\Support\Money;
use App\Support\VietQr;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsCampeFixtures;
use Tests\TestCase;

final class StayFolioTest extends TestCase
{
    use BuildsCampeFixtures;
    use RefreshDatabase;

    /** A pay-at-branch stay (1.000.000 ₫/night) that started today, checked in by staff. */
    private function inHouse(int $nights = 2, ?User $guest = null): Reservation
    {
        $branch = $this->branch();
        $reservation = $this->book($this->accommodationType($branch, units: 2), $this->stay(0, $nights), $guest);
        app(ReservationService::class)->checkIn(User::factory()->staff($branch)->create(), $reservation);

        return $reservation->fresh();
    }

    private function drink(Reservation $stay, PaymentMethod $method = PaymentMethod::ChargeToStay, string $key = 'd1'): Order
    {
        $m = $this->menuProduct($stay->branch);

        return app(OrderService::class)->place(
            $stay->user,
            $stay->branch,
            [new CartLine('l1', $m['product']->id, $m['large'], [$m['iced']], 2)], // 2 × 50.000
            new CheckoutDetails('Minh', '0987654321', null, OrderType::SiteDelivery, null, null, $stay->id),
            $method,
            $key,
        );
    }

    private function sepay(string $reference, int $amount): void
    {
        $this->call('POST', route('payments.webhook', 'vietqr'), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_AUTHORIZATION' => 'Apikey testing-sepay-token',
        ], (string) json_encode(['id' => random_int(1, PHP_INT_MAX), 'content' => $reference, 'transferType' => 'in', 'transferAmount' => $amount, 'referenceCode' => 'FT'.random_int(1, PHP_INT_MAX)]))->assertOk();
    }

    public function test_orders_charged_to_the_stay_join_the_folio_and_go_straight_to_the_queue(): void
    {
        $stay = $this->inHouse();
        $order = $this->drink($stay);

        $this->assertSame(OrderStatus::Pending, $order->status);
        $this->assertSame($stay->id, $order->reservation_id);
        $this->assertSame(0, $order->payments()->count());
        $this->assertNotSame('', (string) $order->delivery_location); // defaults to the assigned unit

        $folio = app(FolioService::class)->for($stay->fresh());
        $this->assertSame('2000000.00', $folio->roomTotal->toDecimal());
        $this->assertSame('100000.00', $folio->ordersTotal->toDecimal());
        $this->assertSame('2100000.00', $folio->balance->toDecimal());
        $this->assertSame(BalanceStatus::Unpaid, $folio->status);
        $this->assertSame(StayPhase::InHouse, $stay->fresh()->stayPhase());
    }

    public function test_cancelled_orders_leave_the_folio(): void
    {
        $stay = $this->inHouse();
        $order = $this->drink($stay);
        app(OrderService::class)->cancelByCustomer($stay->user, $order);

        $this->assertSame('2000000.00', app(FolioService::class)->for($stay->fresh())->balance->toDecimal());
    }

    public function test_charge_to_stay_requires_the_customers_own_checked_in_stay(): void
    {
        $branch = $this->branch();
        $upcoming = $this->book($this->accommodationType($branch), $this->stay(5, 1));

        try {
            $this->drink($upcoming);
            $this->fail('A stay that has not started cannot be charged.');
        } catch (PaymentException) {
        }

        $stay = $this->inHouse();
        $m = $this->menuProduct($stay->branch);
        $this->expectException(DomainException::class);
        app(OrderService::class)->place(
            $this->customer(), // someone else
            $stay->branch,
            [new CartLine('l1', $m['product']->id, $m['small'], [$m['iced']], 1)],
            new CheckoutDetails('X', '0987654321', null, OrderType::Pickup, null, null, $stay->id),
            PaymentMethod::ChargeToStay,
            'steal',
        );
    }

    public function test_partial_then_full_vietqr_balance_payments_settle_the_folio(): void
    {
        $stay = $this->inHouse();
        $this->drink($stay);
        $payments = app(PaymentService::class);

        $partial = $payments->createBalancePayment($stay->user, $stay, PaymentMethod::VietQr, Money::of('600000'));
        $this->assertSame(PaymentPurpose::Balance, $partial->purpose);
        $this->assertSame('600000.00', $partial->amount);
        $this->assertSame($partial->id, $payments->createBalancePayment($stay->user, $stay, PaymentMethod::VietQr, Money::of('600000'))->id); // reused

        $this->sepay($partial->reference, 600000);
        $folio = app(FolioService::class)->for($stay->fresh());
        $this->assertSame(BalanceStatus::Partial, $folio->status);
        $this->assertSame('1500000.00', $folio->balance->toDecimal());

        $rest = $payments->createBalancePayment($stay->user, $stay->fresh(), PaymentMethod::VietQr);
        $this->assertSame('1500000.00', $rest->amount);
        $this->sepay($rest->reference, 1500000);

        $folio = app(FolioService::class)->for($stay->fresh());
        $this->assertTrue($folio->isSettled());
        $this->assertSame(BalanceStatus::Paid, $folio->status);
        // The booking's pay-at-branch attempt is closed so it can't be collected twice.
        $this->assertSame(0, $stay->payments()->where('status', PaymentStatus::Pending)->count());
    }

    public function test_balance_amount_limits_and_ownership(): void
    {
        $stay = $this->inHouse();
        $payments = app(PaymentService::class);

        try {
            $payments->createBalancePayment($stay->user, $stay, PaymentMethod::VietQr, Money::of('2500000'));
            $this->fail('Cannot pay more than owed.');
        } catch (PaymentException) {
        }

        try {
            $payments->createBalancePayment($stay->user, $stay, PaymentMethod::VietQr, Money::of('5000'));
            $this->fail('Too small a partial payment.');
        } catch (PaymentException) {
        }

        $this->expectException(AuthorizationException::class);
        $payments->createBalancePayment($this->customer(), $stay, PaymentMethod::VietQr);
    }

    public function test_check_out_needs_a_settled_folio_unless_an_admin_overrides(): void
    {
        $stay = $this->inHouse();
        $this->drink($stay);
        $branchAdmin = User::factory()->branchAdmin($stay->branch)->create();
        $staff = User::factory()->staff($stay->branch)->create();

        try {
            app(ReservationService::class)->checkOut($staff, $stay);
            $this->fail('Unpaid folio must block check-out.');
        } catch (PaymentException $e) {
            $this->assertStringContainsString('2.100.000', $e->getMessage());
        }

        try {
            app(ReservationService::class)->checkOut($staff, $stay, allowOutstanding: true);
            $this->fail('Staff cannot override.');
        } catch (PaymentException) {
        }

        app(ReservationService::class)->checkOut($branchAdmin, $stay, allowOutstanding: true);
        $this->assertSame(ReservationStatus::CheckedOut, $stay->fresh()->status);
        $this->assertDatabaseHas('audit_logs', ['action' => 'reservation.checked_out_with_balance']);
    }

    public function test_desk_payment_settles_the_folio_and_respects_branch_and_role(): void
    {
        $stay = $this->inHouse();
        $payments = app(PaymentService::class);

        try {
            $payments->recordDeskPayment(User::factory()->staff($stay->branch)->create(), $stay, Money::of('100000'), PaymentMethod::PayAtBranch);
            $this->fail('Staff cannot record payments.');
        } catch (AuthorizationException) {
        }

        try {
            $payments->recordDeskPayment(User::factory()->branchAdmin()->create(), $stay, Money::of('100000'), PaymentMethod::PayAtBranch);
            $this->fail('Another branch cannot record payments.');
        } catch (AuthorizationException) {
        }

        $admin = User::factory()->branchAdmin($stay->branch)->create();
        try {
            $payments->recordDeskPayment($admin, $stay, Money::of('3000000'), PaymentMethod::PayAtBranch);
            $this->fail('Cannot record more than owed.');
        } catch (PaymentException) {
        }

        $payment = $payments->recordDeskPayment($admin, $stay, Money::of('2000000'), PaymentMethod::PayAtBranch, 'Tiền mặt');
        $this->assertSame(PaymentPurpose::Desk, $payment->purpose);
        $this->assertSame(PaymentStatus::Succeeded, $payment->status);
        $this->assertTrue(app(FolioService::class)->for($stay->fresh())->isSettled());

        app(ReservationService::class)->checkOut(User::factory()->staff($stay->branch)->create(), $stay->fresh());
        $this->assertSame(StayPhase::Completed, $stay->fresh()->stayPhase());
    }

    public function test_online_check_in_request_window_capacity_and_ownership(): void
    {
        $branch = $this->branch();
        $type = $this->accommodationType($branch, maxGuests: 2);
        $guest = $this->customer();
        $service = app(ReservationService::class);
        $details = new CheckInDetails('Nguyễn An', '0912345678', 2, '15:30', 'Đến muộn');

        $early = $this->book($type, $this->stay(3, 1), $guest);
        try {
            $service->requestCheckIn($guest, $early, $details);
            $this->fail('Too early.');
        } catch (InvalidStateTransition) {
        }

        $tomorrow = $this->book($type, $this->stay(1, 2), $guest);

        try {
            $service->requestCheckIn($guest, $tomorrow, new CheckInDetails('A', '0912345678', 3));
            $this->fail('Over capacity.');
        } catch (InvalidStateTransition) {
        }

        try {
            $service->requestCheckIn($this->customer(), $tomorrow, $details);
            $this->fail('Not the owner.');
        } catch (AuthorizationException) {
        }

        $service->requestCheckIn($guest, $tomorrow, $details);
        $fresh = $tomorrow->fresh();
        $this->assertNotNull($fresh->checkin_requested_at);
        $this->assertSame('15:30', $fresh->checkin_details['arrival_time']);
        $this->assertSame(ReservationStatus::Confirmed, $fresh->status); // staff still verify at the desk
        $this->assertSame(StayPhase::Upcoming, $fresh->stayPhase());

        $this->travel(1)->days();
        $this->assertSame(StayPhase::AwaitingCheckIn, $fresh->fresh()->stayPhase());
    }

    public function test_check_out_request_marks_the_stay_awaiting_check_out(): void
    {
        $stay = $this->inHouse();

        try {
            app(ReservationService::class)->requestCheckOut($this->customer(), $stay);
            $this->fail('Not the owner.');
        } catch (AuthorizationException) {
        }

        app(ReservationService::class)->requestCheckOut($stay->user, $stay);
        app(ReservationService::class)->requestCheckOut($stay->user, $stay); // idempotent

        $this->assertSame(StayPhase::AwaitingCheckOut, $stay->fresh()->stayPhase());
    }

    public function test_branch_vietqr_account_and_transfer_prefix_are_used(): void
    {
        $settings = app(PaymentSettingsService::class);
        $super = User::factory()->superAdmin()->create();
        $current = $settings->vietQr();
        $settings->updateVietQr($super, [...$current, 'transfer_prefix' => 'campe']);

        $branch = $this->branch();
        $settings->updateVietQr($super, ['enabled' => true, 'bank_bin' => '970422', 'account_number' => '777888999', 'account_name' => 'Campe Da Lat'], $branch->id);
        $this->app->forgetScopedInstances();

        $payment = $this->book($this->accommodationType($branch, price: '300000.00'), $this->stay(9, 1), method: PaymentMethod::VietQr)->payments()->sole();
        $instruction = app(PaymentService::class)->instructionFor($payment);

        $this->assertSame('CAMPE '.$payment->reference, $instruction->details['Transfer content']);
        $this->assertSame(VietQr::payload('970422', '777888999', 300000, 'CAMPE '.$payment->reference), $instruction->qrPayload);

        // Other branches keep the default account.
        $other = $this->book($this->accommodationType(price: '300000.00'), $this->stay(9, 1), method: PaymentMethod::VietQr)->payments()->sole();
        $this->assertSame($current['account_number'], app(PaymentService::class)->instructionFor($other)->details['Account number']);
    }
}
