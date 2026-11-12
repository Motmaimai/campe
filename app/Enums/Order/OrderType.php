<?php

declare(strict_types=1);

namespace App\Enums\Order;

use Filament\Support\Contracts\HasLabel;

enum OrderType: string implements HasLabel
{
    /** Collect at the coffee counter. */
    case Pickup = 'pickup';
    /** Served at a table in the branch's coffee area. */
    case DineIn = 'dine_in';
    /** Delivered to the guest's tent/cabin inside the branch (branch must offer it). */
    case SiteDelivery = 'site_delivery';

    public function getLabel(): string
    {
        return match ($this) {
            self::Pickup => 'Nhận tại quầy',
            self::DineIn => 'Dùng tại chỗ',
            self::SiteDelivery => 'Giao tới lều/nhà gỗ',
        };
    }

    public function requiresLocation(): bool
    {
        return $this !== self::Pickup;
    }
}
