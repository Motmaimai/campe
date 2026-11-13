<?php

declare(strict_types=1);

namespace Tests\Feature\Reservation;

use App\Enums\Branch\BranchStatus;
use App\Enums\Payment\PaymentMethod;
use App\Enums\Payment\PaymentStatus;
use App\Enums\Reservation\ReservationStatus;
use App\Exceptions\Domain\AccommodationUnavailable;
use App\Exceptions\Domain\BranchNotAcceptingBusiness;
use App\Exceptions\Domain\InvalidStateTransition;
use App\Exceptions\Domain\PaymentException;
use App\Models\AuditLog;
use App\Models\Reservation;
use App\Models\User;
use App\Services\Payment\PaymentService;
use App\Services\Reservation\ReservationService;
use App\Services\Reservation\RoomInventoryService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsCampeFixtures;
use Tests\Concerns\SendsSandboxWebhooks;
use Tests\TestCase;

final class BookingWorkflowTest extends TestCase
{
    use BuildsCampeFixtures;
    use RefreshDatabase;
    use SendsSandboxWebhooks;

    public function test_pay_at_branch_booking_is_confirmed_with_a_pending_payment_and_night_snapshots(): void
    {
        $type = $this->accommodationType(units: 2, price: '900000.00');

        $reservation = $this->book($type, $this->stay(10, 3));

        $this->assertSame(ReservationStatus::Confirmed, $reservation->status);
        $this->assertSame(3, $reservation->nights);
        $this->assertSame('2700000.00', $reservation->total);
        $this->assertCount(3, $reservation->nightsBreakdown);
        $this->assertNull($reservation->hold_expires_at);

        $payment = $reservation->payments()->sole();
        $this->assertSame(PaymentStatus::Pending, $payment->status);
        $this->assertSame('2700000.00', $payment->amount);
        $this->assertSame('offline', $payment->gateway);
    }

    public function test_it_prevents_overbooking_the_last_unit(): void
    {
        $type = $this->accommodationType(units: 1);
        $this->book($type, $this->stay(10, 2));

        $this->expectException(AccommodationUnavailable::class);
        $this->book($type, $this->stay(11, 2));
    }

    public function test_a_stale_availability_check_does_not_allow_a_concurrent_second_booking(): void
    {
        $type = $this->accommodationType(units: 1);
        $period = $this->stay(10, 2);

        // Both customers saw availability before either booked (the race window).
        $this->assertSame(1, app(RoomInventoryService::class)->availableUnits($type, $period));
        $this->assertSame(1, app(RoomInventoryService::class)->availableUnits($type, $period));

        $this->book($type, $period);

        try {
            $this->book($type, $period);
            $this->fail('Second booking must be rejected by the locked re-check.');
        } catch (AccommodationUnavailable) {
            $this->assertSame(1, Reservation::query()->count());
        }
    }

    public function test_multiple_units_of_a_type_can_be_sold_until_inventory_is_exhausted(): void
    {
        $type = $this->accommodationType(units: 3);
        $period = $this->stay(10, 1);

        $this->book($type, $period, quantity: 2);
        $this->book($type, $period, quantity: 1);

        $this->expectException(AccommodationUnavailable::class);
        $this->book($type, $period, quantity: 1);
    }

    public function test_guest_count_beyond_capacity_requires_more_units(): void
    {
        $type = $this->accommodationType(units: 2, price: '1000000.00', maxGuests: 2);

        $reservation = $this->book($type, $this->stay(10, 1), guests: 4, quantity: 1);

        $this->assertSame(2, $reservation->quantity);
        $this->assertSame('2000000.00', $reservation->total);
    }

    public function test_same_idempotency_key_returns_the_same_reservation(): void
    {
        $type = $this->accommodationType(units: 5);
        $customer = $this->customer();

        $first = $this->book($type, $this->stay(10, 1), $customer, key: 'checkout-123');
        $second = $this->book($type, $this->stay(10, 1), $customer, key: 'checkout-123');

        $this->assertTrue($first->is($second));
        $this->assertSame(1, Reservation::query()->count());
        $this->assertSame(1, $first->payments()->count());
    }

    public function test_inactive_branch_cannot_be_booked(): void
    {
        $branch = $this->branch(['status' => BranchStatus::TemporarilyClosed]);
        $type = $this->accommodationType($branch);

        $this->expectException(BranchNotAcceptingBusiness::class);
        $this->book($type, $this->stay(10, 1));
    }

    public function test_prepaid_booking_holds_inventory_until_the_hold_expires(): void
    {
        $type = $this->accommodationType(units: 1);
        $period = $this->stay(10, 2);

        $held = $this->book($type, $period, method: PaymentMethod::BankTransfer);

        $this->assertSame(ReservationStatus::PendingPayment, $held->status);
        $this->assertNotNull($held->hold_expires_at);
        $this->assertSame(0, app(RoomInventoryService::class)->availableUnits($type, $period));

        $this->travelTo($held->hold_expires_at->addSecond());

        // Inventory is released even before the scheduler runs.
        $this->assertSame(1, app(RoomInventoryService::class)->availableUnits($type, $period));

        $this->assertSame(1, app(ReservationService::class)->expireStaleHolds());
        $this->assertSame(ReservationStatus::Expired, $held->fresh()->status);
        $this->assertSame(PaymentStatus::Expired, $held->payments()->sole()->status);
    }

    public function test_cancellation_releases_inventory_and_closes_pending_payments(): void
    {
        $type = $this->accommodationType(units: 1);
        $period = $this->stay(10, 2);
        $customer = $this->customer();
        $reservation = $this->book($type, $period, $customer);

        app(ReservationService::class)->cancel($reservation, $customer, 'Change of plans');

        $reservation->refresh();
        $this->assertSame(ReservationStatus::Cancelled, $reservation->status);
        $this->assertSame(PaymentStatus::Cancelled, $reservation->payments()->sole()->status);
        $this->assertSame(1, app(RoomInventoryService::class)->availableUnits($type, $period));
    }

    public function test_customer_cannot_cancel_someone_elses_reservation(): void
    {
        $reservation = $this->book($this->accommodationType(), $this->stay(10, 1));

        $this->expectException(AuthorizationException::class);
        app(ReservationService::class)->cancel($reservation, $this->customer());
    }

    public function test_online_payment_failure_keeps_the_hold_and_a_retry_can_succeed(): void
    {
        $type = $this->accommodationType(units: 1);
        $customer = $this->customer();
        $reservation = $this->book($type, $this->stay(10, 1), $customer, PaymentMethod::Online);
        $first = $reservation->payments()->sole();

        $this->sandboxWebhook($first, 'payment.failed', ['failure_reason' => 'Card declined'])->assertOk();

        $this->assertSame(PaymentStatus::Failed, $first->fresh()->status);
        $this->assertSame(ReservationStatus::PendingPayment, $reservation->fresh()->status);

        $retry = app(ReservationService::class)->retryPayment($customer, $reservation->fresh(), PaymentMethod::Online);
        $this->assertNotSame($first->id, $retry->id);

        $this->sandboxWebhook($retry)->assertOk();

        $this->assertSame(PaymentStatus::Succeeded, $retry->fresh()->status);
        $this->assertSame(ReservationStatus::Confirmed, $reservation->fresh()->status);
        $this->assertSame('0.00', $reservation->fresh()->balanceDueMoney()->toDecimal());
    }

    public function test_late_payment_is_honoured_when_inventory_is_still_free(): void
    {
        $type = $this->accommodationType(units: 1);
        $reservation = $this->book($type, $this->stay(10, 1), method: PaymentMethod::Online);
        $payment = $reservation->payments()->sole();

        $this->travelTo($reservation->hold_expires_at->addMinute());
        $this->sandboxWebhook($payment)->assertOk();

        $this->assertSame(ReservationStatus::Confirmed, $reservation->fresh()->status);
    }

    public function test_late_payment_is_not_fulfilled_when_inventory_was_resold(): void
    {
        $type = $this->accommodationType(units: 1);
        $period = $this->stay(10, 1);
        $reservation = $this->book($type, $period, method: PaymentMethod::Online);
        $payment = $reservation->payments()->sole();

        $this->travelTo($reservation->hold_expires_at->addMinute());
        $this->book($type, $period); // someone else takes the released unit

        $this->sandboxWebhook($payment)->assertOk();

        $this->assertSame(ReservationStatus::Expired, $reservation->fresh()->status);
        $this->assertTrue(AuditLog::query()->where('action', 'reservation.paid_but_not_fulfillable')->exists());
        $this->assertSame(1, Reservation::query()->where('status', ReservationStatus::Confirmed)->count());
    }

    public function test_retry_is_refused_after_the_hold_expired(): void
    {
        $customer = $this->customer();
        $reservation = $this->book($this->accommodationType(), $this->stay(10, 1), $customer, PaymentMethod::Online);
        $this->travelTo($reservation->hold_expires_at->addMinute());

        $this->expectException(PaymentException::class);
        app(ReservationService::class)->retryPayment($customer, $reservation, PaymentMethod::Online);
    }

    public function test_check_in_requires_the_right_date_and_assigns_a_unit(): void
    {
        $branch = $this->branch();
        $type = $this->accommodationType($branch, units: 2);
        $reservation = $this->book($type, $this->stay(0, 2));
        $staff = User::factory()->staff($branch)->create();
        $service = app(ReservationService::class);

        $service->checkIn($staff, $reservation);
        $this->assertSame(ReservationStatus::CheckedIn, $reservation->fresh()->status);
        $this->assertCount(1, $reservation->fresh()->units);

        // The stay must be paid before check-out: a Branch Admin records the cash taken at the desk.
        app(PaymentService::class)->recordDeskPayment(
            User::factory()->branchAdmin($branch)->create(), $reservation->fresh(), $reservation->totalMoney(), PaymentMethod::PayAtBranch,
        );

        $service->checkOut($staff, $reservation->fresh());
        $this->assertSame(ReservationStatus::CheckedOut, $reservation->fresh()->status);

        $this->expectException(InvalidStateTransition::class);
        $service->checkIn($staff, $reservation->fresh());
    }

    public function test_early_check_in_is_rejected(): void
    {
        $branch = $this->branch();
        $reservation = $this->book($this->accommodationType($branch), $this->stay(3, 1));

        $this->expectException(InvalidStateTransition::class);
        app(ReservationService::class)->checkIn(User::factory()->staff($branch)->create(), $reservation);
    }

    public function test_expired_reservation_cannot_be_confirmed_by_check_in(): void
    {
        $branch = $this->branch();
        $reservation = $this->book($this->accommodationType($branch), $this->stay(0, 1), method: PaymentMethod::BankTransfer);
        $this->travelTo($reservation->hold_expires_at->addMinute());
        app(ReservationService::class)->expireStaleHolds();

        $this->expectException(InvalidStateTransition::class);
        app(ReservationService::class)->checkIn(User::factory()->staff($branch)->create(), $reservation->fresh());
    }

    public function test_assigning_a_unit_already_used_by_an_overlapping_stay_is_rejected(): void
    {
        $branch = $this->branch();
        $type = $this->accommodationType($branch, units: 2);
        $admin = User::factory()->branchAdmin($branch)->create();
        $unit = $type->units()->first();
        $service = app(ReservationService::class);

        $a = $this->book($type, $this->stay(10, 3));
        $b = $this->book($type, $this->stay(12, 2));
        $c = $this->book($type, $this->stay(13, 1)); // starts on a's check-out day

        $service->assignUnits($admin, $a, [$unit->id]);
        $service->assignUnits($admin, $c, [$unit->id]); // no overlap with a: allowed

        $this->expectException(AccommodationUnavailable::class);
        $service->assignUnits($admin, $b, [$unit->id]);
    }

    public function test_staff_of_another_branch_cannot_check_in(): void
    {
        $reservation = $this->book($this->accommodationType(), $this->stay(0, 1));
        $otherStaff = User::factory()->staff()->create();

        $this->expectException(AuthorizationException::class);
        app(ReservationService::class)->checkIn($otherStaff, $reservation);
    }
}
