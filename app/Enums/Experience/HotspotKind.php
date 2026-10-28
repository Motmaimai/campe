<?php

declare(strict_types=1);

namespace App\Enums\Experience;

use Filament\Support\Contracts\HasLabel;

enum HotspotKind: string implements HasLabel
{
    case Accommodation = 'accommodation';
    case Coffee = 'coffee';
    case Reception = 'reception';
    case Facility = 'facility';
    case Parking = 'parking';
    case Trail = 'trail';
    case Viewpoint = 'viewpoint';

    public function getLabel(): string
    {
        return match ($this) {
            self::Accommodation => 'Accommodation',
            self::Coffee => 'Coffee bar',
            self::Reception => 'Reception',
            self::Facility => 'Facility',
            self::Parking => 'Parking',
            self::Trail => 'Trail / path',
            self::Viewpoint => 'Viewpoint',
        };
    }
}
