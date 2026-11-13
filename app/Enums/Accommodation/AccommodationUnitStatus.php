<?php

declare(strict_types=1);

namespace App\Enums\Accommodation;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Operational state of one physical unit (a specific tent/cabin).
 * Only `Active` units count toward sellable inventory.
 */
enum AccommodationUnitStatus: string implements HasColor, HasLabel
{
    case Active = 'active';
    case Maintenance = 'maintenance';
    case Retired = 'retired';

    public function getLabel(): string
    {
        return ['active' => 'Hoạt động', 'maintenance' => 'Bảo trì', 'retired' => 'Ngừng sử dụng'][$this->value] ?? $this->value;
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Active => 'success',
            self::Maintenance => 'warning',
            self::Retired => 'gray',
        };
    }
}
