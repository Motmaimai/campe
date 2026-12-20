<?php

declare(strict_types=1);

namespace App\Enums\Promotion;

use Filament\Support\Contracts\HasLabel;

/** Which kind of sale a promotion may discount. */
enum PromotionChannel: string implements HasLabel
{
    case Stay = 'stay';
    case OnlineOrder = 'online_order';
    case Pos = 'pos';

    public function getLabel(): string
    {
        return match ($this) {
            self::Stay => 'Đặt chỗ lưu trú',
            self::OnlineOrder => 'Đơn đồ uống online',
            self::Pos => 'Bán tại quầy (POS)',
        };
    }
}
