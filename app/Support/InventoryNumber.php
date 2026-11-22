<?php

declare(strict_types=1);

namespace App\Support;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

final class InventoryNumber
{
    public static function whole(BigDecimal|string|int|float $value): string
    {
        $integer = (string) BigDecimal::of(is_float($value) ? (string) $value : $value)->toScale(0, RoundingMode::Down);

        return preg_replace('/\B(?=(\d{3})+(?!\d))/', '.', $integer);
    }

    public static function vnd(string|int|float $value): string
    {
        return self::whole($value).' ₫';
    }

    public static function stocktakeNote(string $note): string
    {
        return preg_replace_callback('/^Tồn sổ (\d+(?:\.\d+)?) → đếm được (\d+(?:\.\d+)?) · /u',
            fn (array $match): string => 'Tồn sổ '.self::whole($match[1]).' → đếm được '.self::whole($match[2]).' · ',
            $note,
        );
    }
}
