<?php

declare(strict_types=1);

namespace App\Data;

use App\Support\Money;
use Carbon\CarbonImmutable;

/** Server-computed accommodation price. */
final readonly class PriceQuote
{
    /**
     * @param  list<array{date: CarbonImmutable, unit_price: Money, rate: ?string}>  $nights
     */
    public function __construct(
        public array $nights,
        public int $quantity,
        public Money $subtotal,
        public Money $discount,
        public Money $total,
    ) {}

    public function nightCount(): int
    {
        return count($this->nights);
    }

    public function averageNightly(): Money
    {
        $count = max(1, $this->nightCount() * $this->quantity);

        return Money::ofMinor(intdiv($this->subtotal->minor, $count), $this->subtotal->currency);
    }
}
