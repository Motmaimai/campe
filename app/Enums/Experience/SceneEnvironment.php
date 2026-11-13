<?php

declare(strict_types=1);

namespace App\Enums\Experience;

use Filament\Support\Contracts\HasLabel;

/** Visual preset for procedurally generated (demonstration) scenes. */
enum SceneEnvironment: string implements HasLabel
{
    case PineHighland = 'pine_highland';
    case Riverside = 'riverside';
    case Coastal = 'coastal';

    public function getLabel(): string
    {
        return match ($this) {
            self::PineHighland => 'Rừng thông cao nguyên',
            self::Riverside => 'Thung lũng ven sông',
            self::Coastal => 'Đồi cát ven biển',
        };
    }
}
