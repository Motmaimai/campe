<?php

declare(strict_types=1);

namespace App\Enums\Email;

use Filament\Support\Contracts\HasLabel;

enum EmailGroup: string implements HasLabel
{
    case Account = 'account';
    case Reservation = 'reservation';
    case Order = 'order';
    case Payment = 'payment';
    case Care = 'care';

    public function getLabel(): string
    {
        return match ($this) {
            self::Account => 'Tài khoản',
            self::Reservation => 'Đặt chỗ & lưu trú',
            self::Order => 'Đơn hàng',
            self::Payment => 'Thanh toán',
            self::Care => 'Chăm sóc khách hàng',
        };
    }
}
