<?php

declare(strict_types=1);

namespace App\Data;

use App\Enums\Accommodation\AccommodationKind;

final readonly class BranchSearchCriteria
{
    /** @param list<int> $amenityIds */
    public function __construct(
        public ?int $provinceId = null,
        public ?string $search = null,
        public array $amenityIds = [],
        public ?AccommodationKind $accommodationKind = null,
    ) {}
}
