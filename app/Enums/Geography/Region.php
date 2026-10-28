<?php

declare(strict_types=1);

namespace App\Enums\Geography;

use Filament\Support\Contracts\HasLabel;

enum Region: string implements HasLabel
{
    case North = 'north';
    case Central = 'central';
    case South = 'south';

    public function getLabel(): string
    {
        return match ($this) {
            self::North => 'Northern Vietnam',
            self::Central => 'Central Vietnam & Highlands',
            self::South => 'Southern Vietnam',
        };
    }
}
