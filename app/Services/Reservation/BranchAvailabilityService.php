<?php

declare(strict_types=1);

namespace App\Services\Reservation;

use App\Data\AvailabilityResult;
use App\Data\StayPeriod;
use App\Enums\Accommodation\AccommodationKind;
use App\Models\AccommodationType;
use App\Models\Branch;
use Illuminate\Support\Collection;

/** Read-only availability answers for the public search. Booking re-checks under lock. */
final class BranchAvailabilityService
{
    public function __construct(
        private readonly RoomInventoryService $inventory,
        private readonly AccommodationPricingService $pricing,
        private readonly BookingPolicyService $policies,
    ) {}

    /** @return Collection<int, AvailabilityResult> */
    public function search(Branch $branch, StayPeriod $period, int $guests, ?AccommodationKind $kind = null): Collection
    {
        $policy = $this->policies->effective($branch);
        $this->policies->validateStay($branch, $period, $policy);

        return $branch->accommodationTypes()
            ->active()
            ->with('amenities')
            ->when($kind, fn ($q) => $q->where('kind', $kind))
            ->get()
            ->map(function (AccommodationType $type) use ($period, $guests, $policy): AvailabilityResult {
                $needed = $this->unitsNeeded($type, $guests);
                $available = $this->inventory->availableUnits($type, $period);
                $quote = $needed <= (int) config('campe.reservations.max_units_per_booking')
                    ? $this->pricing->quote($type, $period, $needed, $policy['rules']['weekend_days'])
                    : null;

                return new AvailabilityResult($type, $available, $needed, $quote);
            })
            ->sortByDesc(fn (AvailabilityResult $r): int => (int) $r->isBookable())
            ->values();
    }

    public function check(AccommodationType $type, StayPeriod $period, int $guests, int $quantity, ?array $policy = null): AvailabilityResult
    {
        $branch = $type->branch;
        $policy ??= $this->policies->effective($branch);
        $this->policies->validateStay($branch, $period, $policy);

        $quantity = max($quantity, $this->unitsNeeded($type, $guests));

        return new AvailabilityResult(
            $type,
            $this->inventory->availableUnits($type, $period),
            $quantity,
            $this->pricing->quote($type, $period, $quantity, $policy['rules']['weekend_days']),
        );
    }

    public function unitsNeeded(AccommodationType $type, int $guests): int
    {
        return max(1, (int) ceil($guests / max(1, $type->max_guests)));
    }
}
