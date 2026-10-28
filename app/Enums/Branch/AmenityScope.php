<?php

declare(strict_types=1);

namespace App\Enums\Branch;

use Filament\Support\Contracts\HasLabel;

/** Where an amenity can be attached: to a branch, to an accommodation type, or both. */
enum AmenityScope: string implements HasLabel
{
    case Branch = 'branch';
    case Accommodation = 'accommodation';
    case Both = 'both';

    public function getLabel(): string
    {
        return match ($this) {
            self::Branch => 'Branch facility',
            self::Accommodation => 'Accommodation feature',
            self::Both => 'Branch & accommodation',
        };
    }

    /** @return list<self> */
    public static function forBranch(): array
    {
        return [self::Branch, self::Both];
    }

    /** @return list<self> */
    public static function forAccommodation(): array
    {
        return [self::Accommodation, self::Both];
    }
}
