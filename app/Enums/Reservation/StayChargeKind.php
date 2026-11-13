<?php

declare(strict_types=1);

namespace App\Enums\Reservation;

use Filament\Support\Contracts\HasLabel;

enum StayChargeKind: string implements HasLabel
{
    /** Extra service or surcharge (late check-out, firewood, extra bed…). */
    case Charge = 'charge';
    case Discount = 'discount';

    public function getLabel(): string
    {
        return match ($this) {
            self::Charge => 'Phụ phí / dịch vụ phát sinh',
            self::Discount => 'Giảm giá',
        };
    }
}
