<?php

declare(strict_types=1);

namespace App\Enums\Staff;

use Filament\Support\Contracts\HasLabel;

enum CommissionSource: string implements HasLabel
{
    /** The guest arrived through the staff member's link or typed their code at checkout. */
    case Link = 'link';
    /** The staff member claimed a booking the guest made without the code. */
    case Claim = 'claim';
    /** A manager attributed the booking. */
    case Manual = 'manual';

    public function getLabel(): string
    {
        return match ($this) {
            self::Link => 'Link / mã giới thiệu',
            self::Claim => 'Nhân viên khai báo',
            self::Manual => 'Quản lý ghi nhận',
        };
    }
}
