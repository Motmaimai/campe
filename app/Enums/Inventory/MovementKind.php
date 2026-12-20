<?php

declare(strict_types=1);

namespace App\Enums\Inventory;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum MovementKind: string implements HasColor, HasLabel
{
    case Receipt = 'receipt';
    case Sale = 'sale';
    /** Undoes an order's sale issue after cancellation (stock comes back). */
    case SaleReversal = 'sale_reversal';
    case Waste = 'waste';
    case Stocktake = 'stocktake';

    public function getLabel(): string
    {
        return match ($this) {
            self::Receipt => 'Nhập kho',
            self::Sale => 'Xuất theo đơn',
            self::SaleReversal => 'Hoàn kho đơn hủy',
            self::Waste => 'Hao hụt',
            self::Stocktake => 'Kiểm kê',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Receipt => 'success',
            self::Sale => 'gray',
            self::SaleReversal => 'info',
            self::Waste => 'danger',
            self::Stocktake => 'warning',
        };
    }
}
