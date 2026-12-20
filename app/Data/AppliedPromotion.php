<?php

declare(strict_types=1);

namespace App\Data;

use App\Models\Promotion;
use App\Support\Money;

final readonly class AppliedPromotion
{
    public function __construct(
        public Promotion $promotion,
        public Money $amount,
    ) {}

    public function label(): string
    {
        return $this->promotion->code !== null
            ? $this->promotion->code.' · '.$this->promotion->name
            : $this->promotion->name;
    }
}
