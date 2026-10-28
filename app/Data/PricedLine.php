<?php

declare(strict_types=1);

namespace App\Data;

use App\Models\ModifierOption;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Support\Money;
use Illuminate\Support\Collection;

final readonly class PricedLine
{
    /** @param Collection<int, ModifierOption> $options */
    public function __construct(
        public CartLine $line,
        public Product $product,
        public ProductVariant $variant,
        public Collection $options,
        public Money $unitPrice,
        public Money $lineTotal,
    ) {}
}
