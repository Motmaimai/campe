<?php

declare(strict_types=1);

use App\Support\Money;
use Carbon\CarbonImmutable;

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

if (! function_exists('vn_date')) {
    /** "Thứ Năm, 12/11/2026" (or the short "T5, 12/11") in the current locale. */
    function vn_date(?DateTimeInterface $date, bool $short = false): string
    {
        if ($date === null) {
            return '';
        }

        $text = CarbonImmutable::instance($date)->translatedFormat($short ? 'D, d/m' : 'l, d/m/Y');

        return mb_strtoupper(mb_substr($text, 0, 1)).mb_substr($text, 1);
    }
}
