<?php

declare(strict_types=1);

namespace App\Data;

use App\Enums\Accommodation\AccommodationKind;

final readonly class BranchSearchCriteria
{
    public const SORT_RECOMMENDED = 'recommended';

    public const SORT_PRICE_ASC = 'price_asc';

    public const SORT_PRICE_DESC = 'price_desc';

    public const SORT_NAME = 'name';

    /** Nightly price bands (VND), matched against any active stay type of the branch. */
    public const PRICE_BANDS = [
        'under_500k' => [null, 500000],
        '500k_1500k' => [500000, 1500000],
        '1500k_3000k' => [1500000, 3000000],
        'over_3000k' => [3000000, null],
    ];

    /**
     * @param  list<int>  $amenityIds
     * @param  list<AccommodationKind>  $kinds
     */
    public function __construct(
        public ?int $provinceId = null,
        public ?string $search = null,
        public array $amenityIds = [],
        public array $kinds = [],
        public ?string $priceBand = null,
        public string $sort = self::SORT_RECOMMENDED,
    ) {}

    /** Same scope without the facet filters, used to count options for each facet. */
    public function baseScope(): self
    {
        return new self($this->provinceId, $this->search);
    }

    /** @return list<string> */
    public static function sorts(): array
    {
        return [self::SORT_RECOMMENDED, self::SORT_PRICE_ASC, self::SORT_PRICE_DESC, self::SORT_NAME];
    }
}
