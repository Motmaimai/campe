<?php

declare(strict_types=1);

namespace App\Enums\Geography;

use Filament\Support\Contracts\HasLabel;

/** Provincial-level unit type (Resolution 202/2025/QH15, effective 1 July 2025). */
enum ProvinceType: string implements HasLabel
{
    case Municipality = 'municipality';
    case Province = 'province';

    public function getLabel(): string
    {
        return match ($this) {
            self::Municipality => 'Thành phố trực thuộc TW',
            self::Province => 'Tỉnh',
        };
    }
}
