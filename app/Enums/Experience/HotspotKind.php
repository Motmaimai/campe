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
            self::Accommodation => 'Chỗ ở',
            self::Coffee => 'Quầy cà phê',
            self::Reception => 'Lễ tân',
            self::Facility => 'Tiện ích',
            self::Parking => 'Bãi đỗ xe',
            self::Trail => 'Đường mòn',
            self::Viewpoint => 'Điểm ngắm cảnh',
        };
    }
}
