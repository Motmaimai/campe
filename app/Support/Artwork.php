<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Deterministic illustrated landscapes used wherever a real photograph has
 * not been uploaded yet. Purely decorative; never presented as a photo.
 */
final class Artwork
{
    /** Palettes keyed by mood: [sky top, sky bottom, far ridge, mid ridge, near ridge, accent]. */
    public const PALETTES = [
        'dawn' => ['#f3e3cf', '#f7efe2', '#b9c9b7', '#7f9f86', '#2f5d46', '#c8793f'],
        'mist' => ['#dfe7e1', '#f4f1e8', '#c2d0c4', '#8aa893', '#284f3c', '#dc955a'],
        'dusk' => ['#e9c9a9', '#f5e6d3', '#b7a58f', '#7e7a62', '#3a4a35', '#a65f2c'],
        'coast' => ['#e5eef0', '#f6f1e5', '#c7d6d2', '#9fbcb3', '#4c7d4e', '#c8793f'],
    ];

    /** SVG path for a ridge line across a 1200×600 canvas. */
    public static function ridge(int $seed, float $baseline, float $amplitude, int $peaks = 6): string
    {
        mt_srand($seed);
        $points = [];
        $steps = $peaks * 4;

        for ($i = 0; $i <= $steps; $i++) {
            $x = 1200 * $i / $steps;
            $wave = sin($i / 4 * M_PI) * 0.6 + (mt_rand(0, 1000) / 1000 - 0.5) * 0.8;
            $points[] = sprintf('%.1f %.1f', $x, $baseline - abs($wave) * $amplitude);
        }

        mt_srand();

        return 'M0 600 L0 '.$baseline.' L'.implode(' L', $points).' L1200 600 Z';
    }

    public static function moodFor(?string $environment, int $seed): string
    {
        return match ($environment) {
            'coastal' => 'coast',
            'riverside' => 'mist',
            'pine_highland' => $seed % 2 === 0 ? 'dawn' : 'mist',
            default => array_keys(self::PALETTES)[$seed % count(self::PALETTES)],
        };
    }
}
