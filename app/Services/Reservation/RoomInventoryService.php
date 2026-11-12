<?php

declare(strict_types=1);

namespace App\Services\Reservation;

use App\Data\StayPeriod;
use App\Enums\Accommodation\AccommodationUnitStatus;
use App\Enums\Reservation\ReservationStatus;
use App\Models\AccommodationType;
use App\Models\AccommodationUnit;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Inventory facts. Two levels:
 *
 * Pass $locking = true when calling inside a transaction that holds the
 * accommodation-type lock: the reads then use LOCK IN SHARE MODE, which always
 * sees the latest committed rows. Plain reads under MySQL/MariaDB's default
 * REPEATABLE READ use the transaction's snapshot, which may predate bookings
 * committed while this request waited for the lock (that caused overbooking).
 *
 *  - Type level: sellable units (active units) vs. Σ quantity booked per night.
 *  - Unit level: which physical units are not assigned to an overlapping occupying reservation.
 */
final class RoomInventoryService
{
    public function sellableUnitCount(AccommodationType $type, bool $locking = false): int
    {
        return $type->units()->where('status', AccommodationUnitStatus::Active)
            ->when($locking, fn ($q) => $q->sharedLock())
            ->count();
    }

    /**
     * Highest number of units booked on any night of the period.
     */
    public function peakBookedUnits(int $accommodationTypeId, StayPeriod $period, ?int $excludeReservationId = null, bool $locking = false): int
    {
        $perNight = DB::table('reservation_nights as rn')
            ->join('reservations as r', 'r.id', '=', 'rn.reservation_id')
            ->where('rn.accommodation_type_id', $accommodationTypeId)
            ->whereBetween('rn.date', [$period->checkIn->toDateString(), $period->lastNight()->toDateString()])
            ->when($excludeReservationId, fn (QueryBuilder $q, int $id) => $q->where('r.id', '!=', $id))
            ->where(fn (QueryBuilder $q) => $this->applyOccupying($q))
            ->groupBy('rn.date')
            ->when($locking, fn (QueryBuilder $q) => $q->sharedLock())
            ->selectRaw('SUM(rn.quantity) as booked')
            ->pluck('booked');

        return (int) $perNight->max();
    }

    public function availableUnits(AccommodationType $type, StayPeriod $period, ?int $excludeReservationId = null, bool $locking = false): int
    {
        return max(0, $this->sellableUnitCount($type, $locking) - $this->peakBookedUnits($type->id, $period, $excludeReservationId, $locking));
    }

    /**
     * Active units of the type not assigned to another occupying reservation overlapping the period.
     *
     * @return Collection<int, AccommodationUnit>
     */
    public function freeUnits(AccommodationType $type, StayPeriod $period, ?int $excludeReservationId = null, bool $locking = false): Collection
    {
        $busyUnitIds = DB::table('reservation_units as ru')
            ->join('reservations as r', 'r.id', '=', 'ru.reservation_id')
            ->where('r.accommodation_type_id', $type->id)
            ->when($excludeReservationId, fn (QueryBuilder $q, int $id) => $q->where('r.id', '!=', $id))
            // Half-open overlap: existing.check_in < new.check_out AND existing.check_out > new.check_in
            ->where('r.check_in', '<', $period->checkOut->toDateString())
            ->where('r.check_out', '>', $period->checkIn->toDateString())
            ->where(fn (QueryBuilder $q) => $this->applyOccupying($q))
            ->when($locking, fn (QueryBuilder $q) => $q->sharedLock())
            ->pluck('ru.accommodation_unit_id');

        return $type->units()
            ->where('status', AccommodationUnitStatus::Active)
            ->whereNotIn('id', $busyUnitIds)
            ->when($locking, fn ($q) => $q->sharedLock())
            ->get();
    }

    private function applyOccupying(QueryBuilder $q): void
    {
        $q->whereIn('r.status', [ReservationStatus::Confirmed->value, ReservationStatus::CheckedIn->value])
            ->orWhere(fn (QueryBuilder $q) => $q
                ->where('r.status', ReservationStatus::PendingPayment->value)
                ->where('r.hold_expires_at', '>', now()));
    }
}
