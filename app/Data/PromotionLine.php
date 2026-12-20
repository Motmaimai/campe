<?php

declare(strict_types=1);

namespace App\Data;

use App\Support\Money;

/** One priced line a promotion may target (a stay, or a menu item). */
final readonly class PromotionLine
{
    public function __construct(
        public Money $amount,
        public ?int $accommodationTypeId = null,
        public ?int $productId = null,
        public ?int $menuCategoryId = null,
    ) {}
}
