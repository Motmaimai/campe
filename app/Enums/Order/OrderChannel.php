<?php

declare(strict_types=1);

namespace App\Enums\Order;

use Filament\Support\Contracts\HasLabel;

/** Where an order was taken. */
enum OrderChannel: string implements HasLabel
{
    /** Placed by a customer on the website. */
    case Online = 'online';
    /** Rung up by branch staff at the counter (POS). */
    case Pos = 'pos';

    public function getLabel(): string
    {
        return match ($this) {
            self::Online => 'Trực tuyến',
            self::Pos => 'Tại quầy (POS)',
        };
    }
}
