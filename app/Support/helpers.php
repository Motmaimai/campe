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

if (! function_exists('format_menu_price')) {
    /** Menu-board style VND price: 35000 → "35k", 35500 → "35.500". */
    function format_menu_price(string|int|Money|null $amount): string
    {
        if ($amount === null) {
            return '—';
        }

        $dong = intdiv(($amount instanceof Money ? $amount : Money::of($amount))->minor, 100);

        return $dong % 1000 === 0 ? number_format(intdiv($dong, 1000), 0, ',', '.').'k' : number_format($dong, 0, ',', '.');
    }
}

if (! function_exists('vn_minutes')) {
    /** A duration in minutes as "7 giờ 30 phút", "45 phút" or "8 giờ". */
    function vn_minutes(int $minutes): string
    {
        $hours = intdiv(max(0, $minutes), 60);
        $rest = max(0, $minutes) % 60;

        return match (true) {
            $hours === 0 => $rest.' phút',
            $rest === 0 => $hours.' giờ',
            default => $hours.' giờ '.$rest.' phút',
        };
    }
}
