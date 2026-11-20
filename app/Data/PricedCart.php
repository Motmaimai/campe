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

    /** The same cart with a (validated) discount off the subtotal; included tax follows the new total. */
    public function withDiscount(Money $discount): self
    {
        $total = $this->subtotal->minus($discount);
        $pct = (int) config('campe.orders.included_tax_percent');
        $tax = Money::ofMinor($pct > 0 ? intdiv($total->minor * $pct, 100 + $pct) : 0, $total->currency);

        return new self($this->lines, $this->problems, $this->subtotal, $discount, $tax, $total);
    }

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
