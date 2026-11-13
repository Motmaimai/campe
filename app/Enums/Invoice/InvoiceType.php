<?php

declare(strict_types=1);

namespace App\Enums\Invoice;

use Filament\Support\Contracts\HasLabel;

enum InvoiceType: string implements HasLabel
{
    case Booking = 'booking';
    case Checkout = 'checkout';
    case Order = 'order';

    public function getLabel(): string
    {
        return match ($this) {
            self::Booking => 'Hóa đơn đặt chỗ',
            self::Checkout => 'Hóa đơn trả phòng',
            self::Order => 'Hóa đơn đơn hàng',
        };
    }
}
