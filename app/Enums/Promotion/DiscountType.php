<?php

declare(strict_types=1);

namespace App\Enums\Promotion;

use Filament\Support\Contracts\HasLabel;

enum DiscountType: string implements HasLabel
{
    /** discount_value is a percentage (0–100], optionally capped by max_discount. */
    case Percent = 'percent';
    /** discount_value is a fixed amount in đồng. */
    case Fixed = 'fixed';

    public function getLabel(): string
    {
        return match ($this) {
            self::Percent => 'Giảm theo %',
            self::Fixed => 'Giảm số tiền cố định',
        };
    }
}
