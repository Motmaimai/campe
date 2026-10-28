<?php

declare(strict_types=1);

namespace App\Data;

use App\Support\Money;

final readonly class PricedCart
{
    /**
     * @param  list<PricedLine>  $lines
     * @param  array<string, string>  $problems  cart line id => customer-facing message
     */
    public function __construct(
        public array $lines,
        public array $problems,
        public Money $subtotal,
        public Money $discount,
        public Money $includedTax,
        public Money $total,
    ) {}

    public function isEmpty(): bool
    {
        return $this->lines === [] && $this->problems === [];
    }

    public function hasProblems(): bool
    {
        return $this->problems !== [];
    }

    public function itemCount(): int
    {
        return array_sum(array_map(fn (PricedLine $l): int => $l->line->quantity, $this->lines));
    }
}
