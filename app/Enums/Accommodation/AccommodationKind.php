<?php

declare(strict_types=1);

namespace App\Enums\Accommodation;

use Filament\Support\Contracts\HasLabel;

enum AccommodationKind: string implements HasLabel
{
    case TentPitch = 'tent_pitch';
    case GlampingTent = 'glamping_tent';
    case Cabin = 'cabin';
    case Bungalow = 'bungalow';
    case Dome = 'dome';

    public function getLabel(): string
    {
        return match ($this) {
            self::TentPitch => 'Tent pitch',
            self::GlampingTent => 'Glamping tent',
            self::Cabin => 'Cabin',
            self::Bungalow => 'Bungalow',
            self::Dome => 'Geodesic dome',
        };
    }
}
