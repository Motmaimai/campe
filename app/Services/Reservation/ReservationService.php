<?php

declare(strict_types=1);

namespace App\Services\Reservation;

use App\Data\AppliedPromotion;
use App\Data\CheckInDetails;
use App\Data\GuestDetails;
use App\Data\StayPeriod;
use App\Enums\Accommodation\AccommodationStatus;
use App\Enums\Notification\ActivityEvent;
use App\Enums\Payment\PaymentMethod;
use App\Enums\Payment\PaymentStatus;
use App\Enums\Reservation\ReservationStatus;
use App\Enums\User\Permission;
use App\Events\ActivityOccurred;
use App\Exceptions\Domain\AccommodationUnavailable;
use App\Exceptions\Domain\BranchNotAcceptingBusiness;
use App\Exceptions\Domain\InvalidStateTransition;
use App\Exceptions\Domain\PaymentException;
use App\Models\AccommodationType;
use App\Models\AccommodationUnit;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\ReservationNight;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Payment\PaymentGatewayManager;
use App\Services\Payment\PaymentService;
use App\Services\Promotion\PromotionService;
use App\Services\Stay\FolioService;
use App\Support\CodeGenerator;
use App\Support\Money;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Creates reservations and owns every reservation state transition.
 *
 * Concurrency: book() locks the accommodation_types row (SELECT … FOR UPDATE)
 * before re-checking availability, so two bookings of the same type are
 * serialized and inventory can never be oversold.
 */
final class ReservationService
{
    public function __construct(
        private readonly RoomInventoryService $inventory,
        private readonly AccommodationPricingService $pricing,
        private readonly BranchAvailabilityService $availability,
        private readonly PaymentService $payments,
        private readonly PaymentGatewayManager $gateways,
        private readonly AuditLogger $audit,
        private readonly FolioService $folios,
        private readonly BookingPolicyService $bookingPolicies,
        private readonly BookingDepositService $deposits,
        private readonly PromotionService $promotions,
    ) {}

    public function book(
        User $customer,
        AccommodationType $type,
        StayPeriod $period,
        int $guests,
        int $quantity,
        GuestDetails $guest,
        PaymentMethod $method,
        string $idempotencyKey,
        ?int $expectedPolicyVersion = null,
        ?string $promotionCode = null,
    ): Reservation {
        try {
            return DB::transaction(fn (): Reservation => $this->bookWithinTransaction(
                $customer, $type, $period, $guests, $quantity, $guest, $method, $idempotencyKey, $expectedPolicyVersion, $promotionCode,
            ));
        } catch (UniqueConstraintViolationException $e) {
            // A concurrent request with the same idempotency key won the race.
            return Reservation::query()
                ->where('user_id', $customer->id)
                ->where('idempotency_key', $idempotencyKey)
                ->firstOr(fn () => throw $e);
        }
    }

    private function bookWithinTransaction(
        User $customer,
        AccommodationType $type,
        StayPeriod $period,
        int $guests,
        int $quantity,
        GuestDetails $guest,
        PaymentMethod $method,
        string $idempotencyKey,
        ?int $expectedPolicyVersion,
        ?string $promotionCode,
    ): Reservation {
        // The lock must be the first statement: it serializes bookings of this type,
        // and no snapshot read happens before it (see RoomInventoryService on isolation).
        /** @var AccommodationType $type */
        $type = AccommodationType::query()->whereKey($type->id)->lockForUpdate()->firstOrFail();

        $existing = Reservation::query()
            ->where('user_id', $customer->id)
            ->where('idempotency_key', $idempotencyKey)
            ->first();

        if ($existing !== null) {
            return $existing;
        }

        $branch = $type->branch;

        if (! $branch->isBookable()) {
            throw new BranchNotAcceptingBusiness("{$branch->name} is not accepting reservations right now.");
        }

        if ($type->status !== AccommodationStatus::Active) {
            throw new AccommodationUnavailable("{$type->name} is no longer offered.");
        }

        // Re-validate dates against the branch's own "today" — never trust the caller's period.
        $period = StayPeriod::fromDates($period->checkIn, $period->checkOut, $branch->today());
        $policy = $this->bookingPolicies->effective($branch);
        if ($expectedPolicyVersion !== null && $expectedPolicyVersion !== $policy['version']) {
            throw new PaymentException('Điều kiện đặt chỗ vừa thay đổi. Vui lòng kiểm tra lại giá và chính sách trước khi xác nhận.');
        }
        $this->bookingPolicies->validateStay($branch, $period, $policy);

        if ($guests < 1) {
            throw new AccommodationUnavailable('At least one guest is required.');
        }

        $quantity = max($quantity, $this->availability->unitsNeeded($type, $guests));
        $maxUnits = (int) config('campe.reservations.max_units_per_booking');

        if ($quantity > $maxUnits) {
            throw new AccommodationUnavailable("Online bookings are limited to {$maxUnits} units. Please contact the branch for groups.");
        }

        $quote = $this->pricing->quote($type, $period, $quantity, $policy['rules']['weekend_days']);
        // Promotions are re-evaluated here under row locks; a typed code that can no longer be used aborts the booking.
        // Lock order: accommodation type → promotions → the availability read below. Taking the
        // promotion lock before the locking availability read keeps bookings of different types
        // that share a code from deadlocking on the reservations index gap locks.
        $promotionContext = $this->promotions->contextForStay($type, $quote, $customer->id);
        $promotion = $this->promotions->apply($promotionContext, $promotionCode);
        $available = $this->inventory->availableUnits($type, $period, locking: true);

        if ($available < $quantity) {
            throw new AccommodationUnavailable($available === 0
                ? "{$type->name} is fully booked for these dates."
                : "Only {$available} {$type->name} left for these dates.");
        }

        if (! $this->gateways->isAvailable($method) || ($method === PaymentMethod::PayAtBranch && ! $policy['rules']['pay_at_branch'])) {
            throw new PaymentException('This payment method is not available.');
        }

        $discount = $quote->discount->plus($promotion->discount);
        $total = $quote->subtotal->minus($discount);
        $prepay = $method->requiresPrepayment();
        $deposit = $this->deposits->quote($total, $policy['rules']);
        if (! $prepay && $deposit !== null && ! $deposit->isZero()) {
            throw new PaymentException('Lượt đặt này cần thanh toán tiền cọc để xác nhận.');
        }

        $holdUntil = $prepay ? now()->addMinutes($policy['rules']['hold_minutes'] ?? $this->gateways->holdMinutes($method)) : null;

        $reservation = new Reservation;
        $reservation->forceFill([
            'code' => CodeGenerator::unique(Reservation::class, 'R'),
            'branch_id' => $branch->id,
            'user_id' => $customer->id,
            'accommodation_type_id' => $type->id,
            'check_in' => $period->checkIn,
            'check_out' => $period->checkOut,
            'nights' => $period->nights(),
            'quantity' => $quantity,
            'guests' => $guests,
            'status' => $prepay ? ReservationStatus::PendingPayment : ReservationStatus::Confirmed,
            'payment_method' => $method,
            'guest_name' => $guest->name,
            'guest_email' => $guest->email,
            'guest_phone' => $guest->phone,
            'special_requests' => $guest->specialRequests,
            'currency' => $total->currency,
            'subtotal' => $quote->subtotal->toDecimal(),
            'discount_total' => $discount->toDecimal(),
            'total' => $total->toDecimal(),
            'hold_expires_at' => $holdUntil,
            'confirmed_at' => $prepay ? null : now(),
            'idempotency_key' => $idempotencyKey,
            'booking_policy_snapshot' => $policy + [
                'timezone' => $branch->timezone,
                'check_in' => $period->checkIn->toDateString(),
                'check_out' => $period->checkOut->toDateString(),
                'nights' => $period->nights(),
                'quantity' => $quantity,
                'nightly_prices' => array_map(fn (array $night): array => [
                    'date' => $night['date']->toDateString(),
                    'unit_price' => $night['unit_price']->toDecimal(),
                    'rate' => $night['rate'],
                ], $quote->nights),
                'currency' => $total->currency,
                'total' => $total->toDecimal(),
                'promotions' => array_map(fn (AppliedPromotion $a): array => [
                    'id' => $a->promotion->id, 'name' => $a->promotion->name, 'code' => $a->promotion->code, 'amount' => $a->amount->toDecimal(),
                ], $promotion->applied),
                'deposit' => $deposit?->toDecimal(),
                'hold_expires_at' => $holdUntil?->toISOString(),
            ],
        ])->save();

        foreach ($quote->nights as $night) {
            $row = new ReservationNight;
            $row->forceFill([
                'reservation_id' => $reservation->id,
                'accommodation_type_id' => $type->id,
                'date' => $night['date'],
                'quantity' => $quantity,
                'unit_price' => $night['unit_price']->toDecimal(),
            ])->save();
        }

        $this->promotions->record($promotion, $promotionContext, $reservation);
        $this->payments->createFor($reservation, $method, $holdUntil, $deposit);

        ActivityOccurred::dispatch(ActivityEvent::ReservationCreated, $reservation, ['status' => $reservation->status->value]);

        if ($reservation->status === ReservationStatus::Confirmed) {
            ActivityOccurred::dispatch(ActivityEvent::ReservationConfirmed, $reservation);
        }

        return $reservation;
    }

    /**
     * Called (inside the payment transaction) when a payment for this reservation succeeds.
     * A late payment for an expired hold is honoured only if inventory is still free.
     */
    public function handlePaymentSucceeded(Reservation $reservation): void
    {
        $reservation = Reservation::query()->lockForUpdate()->findOrFail($reservation->id);

        if (in_array($reservation->status, [ReservationStatus::Confirmed, ReservationStatus::CheckedIn, ReservationStatus::CheckedOut], true)) {
            return;
        }

        if ($reservation->status === ReservationStatus::PendingPayment) {
            if ($reservation->hold_expires_at !== null && $reservation->hold_expires_at->isFuture()) {
                $this->confirm($reservation);

                return;
            }

            $type = AccommodationType::query()->whereKey($reservation->accommodation_type_id)->lockForUpdate()->firstOrFail();
            $period = StayPeriod::fromStored($reservation->check_in, $reservation->check_out);

            if ($this->inventory->availableUnits($type, $period, $reservation->id, locking: true) >= $reservation->quantity) {
                $this->confirm($reservation);

                return;
            }

            $this->expire($reservation);
        }

        $this->audit->log('reservation.paid_but_not_fulfillable', $reservation, [
            'status' => $reservation->status->value,
            'note' => 'Payment captured after the reservation ended; refund required.',
        ]);
    }

    public function cancel(Reservation $reservation, User $actor, ?string $reason = null): Reservation
    {
        $isOwner = $reservation->user_id === $actor->id;
        $isManager = $actor->hasPermission(Permission::ReservationsManage) && $actor->canAccessBranch($reservation->branch_id);

        if (! $isOwner && ! $isManager) {
            throw new AuthorizationException('You may not cancel this reservation.');
        }

        return DB::transaction(function () use ($reservation, $actor, $reason, $isManager): Reservation {
            $reservation = Reservation::query()->with('branch')->lockForUpdate()->findOrFail($reservation->id);

            if (! $isManager && ! $reservation->branch->today()->lt($reservation->check_in)) {
                throw new InvalidStateTransition('Reservations can be cancelled online only before the check-in date. Please contact the branch.');
            }

            $this->transition($reservation, ReservationStatus::Cancelled, [
                'cancelled_at' => now(),
                'cancelled_by' => $actor->id,
                'cancellation_reason' => $reason ? mb_substr($reason, 0, 255) : null,
                'hold_expires_at' => null,
            ]);

            $this->payments->closePendingFor($reservation);

            $estimate = $this->bookingPolicies->cancellationEstimate($reservation);
            if ($estimate !== null) {
                $this->audit->log('reservation.cancellation_estimated', $reservation, $estimate, $actor);
            }

            if ($isManager) {
                $this->audit->log('reservation.cancelled_by_staff', $reservation, ['reason' => $reason], $actor);
            }

            return $reservation;
        });
    }

    /** Expire every unpaid hold whose time has passed. Returns the number expired. */
    public function expireStaleHolds(): int
    {
        $ids = Reservation::query()
            ->where('status', ReservationStatus::PendingPayment)
            ->where('hold_expires_at', '<=', now())
            ->pluck('id');

        $count = 0;

        foreach ($ids as $id) {
            DB::transaction(function () use ($id, &$count): void {
                $reservation = Reservation::query()->lockForUpdate()->find($id);

                if ($reservation?->status === ReservationStatus::PendingPayment && $reservation->hold_expires_at?->isPast()) {
                    $this->expire($reservation);
                    $count++;
                }
            });
        }

        return $count;
    }

    public function checkIn(User $actor, Reservation $reservation): Reservation
    {
        $this->authorizeOperation($actor, $reservation, Permission::ReservationsCheckIn);

        return DB::transaction(function () use ($actor, $reservation): Reservation {
            $reservation = Reservation::query()->with(['branch', 'accommodationType', 'units'])->lockForUpdate()->findOrFail($reservation->id);
            $today = $reservation->branch->today();

            if ($today->lt($reservation->check_in) || $today->gte($reservation->check_out)) {
                throw new InvalidStateTransition('Check-in is only possible between the check-in date and the night before check-out.');
            }

            if ($reservation->units->isEmpty()) {
                $this->autoAssignUnits($reservation);
            }

            $this->transition($reservation, ReservationStatus::CheckedIn, ['checked_in_at' => now(), 'checked_in_by' => $actor->id]);
            $this->audit->log('reservation.checked_in', $reservation, [], $actor);

            return $reservation;
        });
    }

    /**
     * Before a check-in handover: make sure units are assigned (same automatic
     * assignment checkIn() does) so the inventory can be listed per unit.
     */
    public function prepareForCheckIn(User $actor, Reservation $reservation): Reservation
    {
        $this->authorizeOperation($actor, $reservation, Permission::ReservationsCheckIn);

        return DB::transaction(function () use ($reservation): Reservation {
            $reservation = Reservation::query()->with(['accommodationType', 'units'])->lockForUpdate()->findOrFail($reservation->id);

            if ($reservation->status !== ReservationStatus::Confirmed) {
                throw new InvalidStateTransition('Chỉ lập biên bản nhận phòng cho đặt chỗ đã xác nhận.');
            }

            if ($reservation->units->isEmpty()) {
                $this->autoAssignUnits($reservation);
            }

            return $reservation->load('units');
        });
    }

    /**
     * Staff complete check-out. The folio (room + orders charged to the stay)
     * must be settled first; only someone allowed to record payments may
     * check a guest out with money still owed (e.g. a company that pays later),
     * and that is audit-logged.
     */
    public function checkOut(User $actor, Reservation $reservation, bool $allowOutstanding = false): Reservation
    {
        $this->authorizeOperation($actor, $reservation, Permission::ReservationsCheckIn);

        return DB::transaction(function () use ($actor, $reservation, $allowOutstanding): Reservation {
            $reservation = Reservation::query()->lockForUpdate()->findOrFail($reservation->id);

            if ($reservation->status !== ReservationStatus::CheckedIn) {
                throw InvalidStateTransition::between('reservation', $reservation->status, ReservationStatus::CheckedOut);
            }

            $folio = $this->folios->for($reservation);

            if (! $folio->isSettled()) {
                if (! $allowOutstanding || ! $actor->hasPermission(Permission::PaymentsRecordOffline)) {
                    throw new PaymentException('Khách còn phải thanh toán '.$folio->balance->format().'. Vui lòng thu đủ trước khi trả phòng.');
                }

                $this->audit->log('reservation.checked_out_with_balance', $reservation, ['balance' => $folio->balance->toDecimal()], $actor);
            }

            $this->transition($reservation, ReservationStatus::CheckedOut, ['checked_out_at' => now(), 'checked_out_by' => $actor->id]);
            $this->audit->log('reservation.checked_out', $reservation, [], $actor);

            return $reservation;
        });
    }

    /**
     * The guest checks in online: confirms their details and party size.
     * Staff still verify identity and hand over the unit (checkIn()).
     */
    public function requestCheckIn(User $customer, Reservation $reservation, CheckInDetails $details): Reservation
    {
        if ($reservation->user_id !== $customer->id) {
            throw new AuthorizationException('You may not check in for this reservation.');
        }

        return DB::transaction(function () use ($reservation, $details): Reservation {
            $reservation = Reservation::query()->with(['branch', 'accommodationType'])->lockForUpdate()->findOrFail($reservation->id);

            if ($reservation->status !== ReservationStatus::Confirmed) {
                throw new InvalidStateTransition('Chỉ đặt chỗ đã xác nhận mới có thể làm thủ tục nhận phòng trực tuyến.');
            }

            if (! $reservation->onlineCheckInOpen()) {
                throw new InvalidStateTransition('Thủ tục nhận phòng trực tuyến mở từ 1 ngày trước ngày nhận phòng.');
            }

            $capacity = $reservation->accommodationType->max_guests * $reservation->quantity;
            if ($details->guests < 1 || $details->guests > $capacity) {
                throw new InvalidStateTransition("Số khách phải từ 1 đến {$capacity}.");
            }

            $first = $reservation->checkin_requested_at === null;

            $reservation->forceFill([
                'checkin_requested_at' => now(),
                'checkin_details' => $details->toArray(),
                'guests' => $details->guests,
            ])->save();

            $this->audit->log('reservation.checkin_requested', $reservation, ['guests' => $details->guests]);

            if ($first) {
                ActivityOccurred::dispatch(ActivityEvent::CheckInRequested, $reservation);
            }

            return $reservation;
        });
    }

    /** The guest asks to check out; staff confirm once the folio is settled. */
    public function requestCheckOut(User $customer, Reservation $reservation): Reservation
    {
        if ($reservation->user_id !== $customer->id) {
            throw new AuthorizationException('You may not check out for this reservation.');
        }

        return DB::transaction(function () use ($reservation): Reservation {
            $reservation = Reservation::query()->lockForUpdate()->findOrFail($reservation->id);

            if ($reservation->status !== ReservationStatus::CheckedIn) {
                throw new InvalidStateTransition('Chỉ có thể yêu cầu trả phòng khi bạn đang lưu trú.');
            }

            if ($reservation->checkout_requested_at !== null) {
                return $reservation; // idempotent
            }

            $reservation->forceFill(['checkout_requested_at' => now()])->save();
            $this->audit->log('reservation.checkout_requested', $reservation);
            ActivityOccurred::dispatch(ActivityEvent::CheckOutRequested, $reservation);

            return $reservation;
        });
    }

    public function markNoShow(User $actor, Reservation $reservation): Reservation
    {
        $this->authorizeOperation($actor, $reservation, Permission::ReservationsManage);

        return DB::transaction(function () use ($actor, $reservation): Reservation {
            $reservation = Reservation::query()->with('branch')->lockForUpdate()->findOrFail($reservation->id);

            $snapshot = $reservation->booking_policy_snapshot;
            $cutoff = $snapshot['rules']['no_show_cutoff'] ?? null;
            $localNow = now($snapshot['timezone'] ?? $reservation->branch->timezone);
            $localDate = $localNow->toDateString();
            $arrivalDate = $reservation->check_in->toDateString();
            $pastCutoff = $cutoff !== null && $localDate === $arrivalDate
                && $localNow->format('H:i') >= max($cutoff, $snapshot['rules']['check_in_time']);

            if ($localDate <= $arrivalDate && ! $pastCutoff) {
                throw new InvalidStateTransition('Chưa tới thời điểm có thể đánh dấu khách vắng mặt.');
            }

            $this->transition($reservation, ReservationStatus::NoShow);
            $this->payments->closePendingFor($reservation);
            $this->audit->log('reservation.no_show', $reservation, [], $actor);

            return $reservation;
        });
    }

    /**
     * Assign specific physical units. Rejects units of another type/branch and
     * units already assigned to an overlapping occupying reservation.
     *
     * @param  list<int>  $unitIds
     */
    public function assignUnits(User $actor, Reservation $reservation, array $unitIds): Reservation
    {
        $this->authorizeOperation($actor, $reservation, Permission::ReservationsManage);

        return DB::transaction(function () use ($actor, $reservation, $unitIds): Reservation {
            $reservation = Reservation::query()->with('accommodationType')->lockForUpdate()->findOrFail($reservation->id);

            if (! in_array($reservation->status, [ReservationStatus::PendingPayment, ReservationStatus::Confirmed, ReservationStatus::CheckedIn], true)) {
                throw new InvalidStateTransition('Units can only be assigned to active reservations.');
            }

            $unitIds = array_values(array_unique(array_map('intval', $unitIds)));

            if (count($unitIds) !== $reservation->quantity) {
                throw new AccommodationUnavailable("Select exactly {$reservation->quantity} unit(s).");
            }

            // Lock the type row so two staff members cannot assign the same unit concurrently.
            AccommodationType::query()->whereKey($reservation->accommodation_type_id)->lockForUpdate()->first();

            $free = $this->inventory
                ->freeUnits($reservation->accommodationType, StayPeriod::fromStored($reservation->check_in, $reservation->check_out), $reservation->id, locking: true)
                ->modelKeys();

            foreach ($unitIds as $unitId) {
                if (! in_array($unitId, $free, true)) {
                    throw new AccommodationUnavailable('One of the selected units is not free for these dates.');
                }
            }

            $reservation->units()->sync($unitIds);
            $this->audit->log('reservation.units_assigned', $reservation, ['unit_ids' => $unitIds], $actor);

            return $reservation->load('units');
        });
    }

    /** Start a new payment attempt after a failed/cancelled one while the hold is still valid. */
    public function retryPayment(User $customer, Reservation $reservation, PaymentMethod $method): Payment
    {
        if ($reservation->user_id !== $customer->id) {
            throw new AuthorizationException('You may not pay for this reservation.');
        }

        return DB::transaction(function () use ($reservation, $method): Payment {
            $reservation = Reservation::query()->lockForUpdate()->findOrFail($reservation->id);

            if ($reservation->status !== ReservationStatus::PendingPayment || ! $reservation->hold_expires_at?->isFuture()) {
                throw new PaymentException('This reservation can no longer be paid. Please make a new booking.');
            }

            if (! $method->requiresPrepayment()) {
                throw new PaymentException('Choose an online or bank transfer payment to secure this hold.');
            }

            if ($reservation->payments()->where('status', PaymentStatus::Pending)->where('method', $method)->exists()) {
                return $reservation->payments()->where('status', PaymentStatus::Pending)->where('method', $method)->firstOrFail();
            }

            $this->payments->closePendingFor($reservation);

            $deposit = $reservation->booking_policy_snapshot['deposit'] ?? null;

            return $this->payments->createFor($reservation, $method, $reservation->hold_expires_at,
                $deposit === null ? null : Money::of($deposit, $reservation->currency));
        });
    }

    private function confirm(Reservation $reservation): void
    {
        $this->transition($reservation, ReservationStatus::Confirmed, [
            'confirmed_at' => now(),
            'hold_expires_at' => null,
        ]);
    }

    private function expire(Reservation $reservation): void
    {
        $this->transition($reservation, ReservationStatus::Expired, ['expired_at' => now()]);
        $this->payments->closePendingFor($reservation, PaymentStatus::Expired);
    }

    private function autoAssignUnits(Reservation $reservation): void
    {
        AccommodationType::query()->whereKey($reservation->accommodation_type_id)->lockForUpdate()->first();

        $free = $this->inventory->freeUnits(
            $reservation->accommodationType,
            StayPeriod::fromStored($reservation->check_in, $reservation->check_out),
            $reservation->id,
            locking: true,
        );

        if ($free->count() < $reservation->quantity) {
            throw new AccommodationUnavailable('No free unit can be assigned automatically. Assign units manually first.');
        }

        $reservation->units()->sync($free->take($reservation->quantity)->map(fn (AccommodationUnit $u): int => $u->id)->all());
    }

    /** @param array<string, mixed> $attributes */
    private function transition(Reservation $reservation, ReservationStatus $to, array $attributes = []): void
    {
        if (! $reservation->status->canTransitionTo($to)) {
            throw InvalidStateTransition::between('reservation', $reservation->status, $to);
        }

        $reservation->forceFill(['status' => $to, ...$attributes])->save();

        if (in_array($to, [ReservationStatus::Cancelled, ReservationStatus::Expired], true)) {
            $this->promotions->release($reservation, $to->value);
        }

        $event = match ($to) {
            ReservationStatus::Confirmed => ActivityEvent::ReservationConfirmed,
            ReservationStatus::Cancelled => ActivityEvent::ReservationCancelled,
            ReservationStatus::Expired => ActivityEvent::ReservationExpired,
            ReservationStatus::CheckedIn => ActivityEvent::CheckedIn,
            ReservationStatus::CheckedOut => ActivityEvent::CheckedOut,
            default => null,
        };

        if ($event !== null) {
            ActivityOccurred::dispatch($event, $reservation);
        }
    }

    private function authorizeOperation(User $actor, Reservation $reservation, Permission $permission): void
    {
        if (! $actor->hasPermission($permission) || ! $actor->canAccessBranch($reservation->branch_id)) {
            throw new AuthorizationException('You may not manage this reservation.');
        }
    }
}
