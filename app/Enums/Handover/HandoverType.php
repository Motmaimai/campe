<?php

declare(strict_types=1);

namespace App\Enums\Handover;

use Filament\Support\Contracts\HasLabel;

/** Room handover document: on arrival or on departure. */
enum HandoverType: string implements HasLabel
{
    case CheckIn = 'check_in';
    case CheckOut = 'check_out';

    public function getLabel(): string
    {
        return match ($this) {
            self::CheckIn => 'Bàn giao nhận phòng',
            self::CheckOut => 'Kiểm tra trả phòng',
        };
    }
}
