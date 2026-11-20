<?php

declare(strict_types=1);

namespace App\Enums\Handover;

use Filament\Support\Contracts\HasLabel;

/** Who signs a handover. */
enum SignerRole: string implements HasLabel
{
    case Customer = 'customer';
    case Staff = 'staff';

    public function getLabel(): string
    {
        return match ($this) {
            self::Customer => 'Khách',
            self::Staff => 'Nhân viên',
        };
    }
}
