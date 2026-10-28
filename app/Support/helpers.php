<?php

declare(strict_types=1);

use App\Support\Money;

if (! function_exists('format_money')) {
    /** Format a decimal amount (as stored) for display. */
    function format_money(string|int|Money|null $amount, string $currency = 'VND'): string
    {
        if ($amount === null) {
            return '—';
        }

        return ($amount instanceof Money ? $amount : Money::of($amount, $currency))->format();
    }
}
