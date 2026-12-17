<?php

declare(strict_types=1);

namespace App\Filament\Support;

/**
 * Admin colour palettes, kept in step with the public site's tokens in
 * resources/css/app.css (forest, ivory, earth). Filament converts the hex
 * values to OKLCH and exposes them as --primary-* / --gray-* variables.
 */
final class CampePalette
{
    /** Brand forest green: buttons, links, active states. */
    public const array FOREST = [
        50 => '#eef4ef',
        100 => '#dbe7de',
        200 => '#b7cfbd',
        300 => '#8bb197',
        400 => '#5e8f6f',
        500 => '#437557',
        600 => '#355f47',
        700 => '#2f5d46',
        800 => '#1f3d2f',
        900 => '#16291f',
        950 => '#0d1912',
    ];

    /**
     * Warm "roast" neutrals: ivory paper in light mode, espresso in dark
     * mode, instead of Filament's cool grays.
     */
    public const array ROAST = [
        50 => '#faf7f1',
        100 => '#f3eee4',
        200 => '#e6dfd1',
        300 => '#d2c8b5',
        400 => '#a89d89',
        500 => '#7d7262',
        600 => '#5f564a',
        700 => '#4a4239',
        800 => '#322c26',
        900 => '#221e1a',
        950 => '#15120f',
    ];
}
