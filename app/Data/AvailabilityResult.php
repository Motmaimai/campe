<?php

declare(strict_types=1);

namespace App\Data;

use App\Models\AccommodationType;

final readonly class AvailabilityResult
{
    public function __construct(
        public AccommodationType $type,
        /** Units of this type still sellable for every night of the stay. */
        public int $availableUnits,
        /** Units needed to fit the requested guests. */
        public int $unitsNeeded,
        public ?PriceQuote $quote,
    ) {}

    public function isBookable(): bool
    {
        return $this->availableUnits >= $this->unitsNeeded && $this->quote !== null;
    }
}
