<?php

declare(strict_types=1);

namespace App\Enums\Branch;

use Filament\Support\Contracts\HasLabel;

enum BranchType: string implements HasLabel
{
    case CampingCoffee = 'camping_coffee';
    case GlampingResort = 'glamping_resort';
    case CoffeeGarden = 'coffee_garden';

    public function getLabel(): string
    {
        return match ($this) {
            self::CampingCoffee => 'Cắm trại & cà phê',
            self::GlampingResort => 'Khu nghỉ glamping',
            self::CoffeeGarden => 'Vườn cà phê',
        };
    }
}
