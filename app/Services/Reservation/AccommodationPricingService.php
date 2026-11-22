<?php

declare(strict_types=1);

namespace App\Services\Reservation;

use App\Data\PriceQuote;
use App\Data\StayPeriod;
use App\Models\AccommodationRate;
use App\Models\AccommodationType;
use App\Support\Money;
use Illuminate\Support\Collection;

/**
 * Nightly pricing: for each night, the highest-priority rate whose date range
 * (and optional weekday filter) covers it; otherwise the type's base price.
 * Price is per unit per night; subtotal = Σ nights × quantity.
 */
final class AccommodationPricingService
{
    public function quote(AccommodationType $type, StayPeriod $period, int $quantity = 1, array $weekendDays = []): PriceQuote
    {
        $currency = (string) config('campe.currency');
        $rates = $this->ratesFor($type, $period);
        $base = Money::of($type->base_price, $currency);

        $nights = [];
        $subtotal = Money::zero($currency);

        foreach ($period->eachNight() as $night) {
            $rate = $rates->first(fn (AccommodationRate $r): bool => ! $r->uses_policy_weekend && $r->appliesTo($night));
            if ($rate === null && in_array($night->dayOfWeek, $weekendDays, true)) {
                $rate = $rates->first(fn (AccommodationRate $r): bool => $r->uses_policy_weekend
                    && $night->betweenIncluded($r->starts_on, $r->ends_on));
            }
            $unitPrice = $rate ? Money::of($rate->nightly_price, $currency) : $base;

            $nights[] = ['date' => $night, 'unit_price' => $unitPrice, 'rate' => $rate?->name];
            $subtotal = $subtotal->plus($unitPrice->times($quantity));
        }

        $discount = Money::zero($currency);

        return new PriceQuote($nights, $quantity, $subtotal, $discount, $subtotal->minus($discount));
    }

    /** @return Collection<int, AccommodationRate> ordered by precedence */
    private function ratesFor(AccommodationType $type, StayPeriod $period): Collection
    {
        return AccommodationRate::query()
            ->where('accommodation_type_id', $type->id)
            ->where('starts_on', '<=', $period->lastNight()->toDateString())
            ->where('ends_on', '>=', $period->checkIn->toDateString())
            ->orderByDesc('priority')
            ->orderByDesc('id')
            ->get();
    }
}
