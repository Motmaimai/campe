<?php

declare(strict_types=1);

namespace App\Services\Reporting;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** Driver-aware SQL fragments (MySQL/MariaDB in production, SQLite in tests) for grouping UTC timestamps by local day. */
final class ReportQuery
{
    public static function localDate(string $column, ?string $timezone = null): string
    {
        $offset = CarbonImmutable::now($timezone ?? (string) config('campe.display_timezone'))->format('P'); // e.g. +07:00

        return match (DB::connection()->getDriverName()) {
            'sqlite' => "date({$column}, '".self::sqliteModifier($offset)."')",
            default => "DATE(CONVERT_TZ({$column}, '+00:00', '{$offset}'))",
        };
    }

    private static function sqliteModifier(string $offset): string
    {
        [$h, $m] = explode(':', ltrim($offset, '+-'));
        $sign = str_starts_with($offset, '-') ? '-' : '+';

        return $sign.((int) $h * 60 + (int) $m).' minutes';
    }
}
