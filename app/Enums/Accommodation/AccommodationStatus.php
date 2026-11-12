<?php

declare(strict_types=1);

namespace App\Enums\Accommodation;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/** Whether an accommodation type is offered for sale. */
enum AccommodationStatus: string implements HasColor, HasLabel
{
    case Active = 'active';
    case Inactive = 'inactive';

    public function getLabel(): string
    {
        return ['active' => 'Đang mở bán', 'inactive' => 'Ngừng bán'][$this->value] ?? $this->value;
    }

    public function getColor(): string
    {
        return $this === self::Active ? 'success' : 'gray';
    }
}
