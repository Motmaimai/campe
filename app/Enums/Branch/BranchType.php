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
            self::CampingCoffee => 'Camping & coffee',
            self::GlampingResort => 'Glamping resort',
            self::CoffeeGarden => 'Coffee garden',
        };
    }
}
