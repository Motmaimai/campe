<?php

declare(strict_types=1);

namespace App\Enums\Handover;

use Filament\Support\Contracts\HasLabel;

/** What an inspection found. */
enum IncidentKind: string implements HasLabel
{
    case Missing = 'missing';
    case Damaged = 'damaged';
    case QuantityMismatch = 'quantity_mismatch';
    case Other = 'other';

    public function getLabel(): string
    {
        return match ($this) {
            self::Missing => 'Thiếu tài sản',
            self::Damaged => 'Hư hỏng',
            self::QuantityMismatch => 'Lệch số lượng',
            self::Other => 'Khác',
        };
    }
}
