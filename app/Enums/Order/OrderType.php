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

    /** POS only: packed to take away. */
    case Takeaway = 'takeaway';

    /** POS only: served at the counter / bar seats. */
    case Counter = 'counter';

    public function getLabel(): string
    {
        return match ($this) {
            self::Pickup => 'Nhận tại quầy',
            self::DineIn => 'Dùng tại chỗ',
            self::SiteDelivery => 'Giao tới lều/nhà gỗ',
            self::Takeaway => 'Mang đi',
            self::Counter => 'Dùng tại quầy',
        };
    }

    public function requiresLocation(): bool
    {
        return in_array($this, [self::DineIn, self::SiteDelivery], true);
    }

    /** @return list<self> types a customer can choose online */
    public static function onlineCases(): array
    {
        return [self::Pickup, self::DineIn, self::SiteDelivery];
    }

    /** @return list<self> types offered at the POS counter (DineIn = a table / service area) */
    public static function posCases(): array
    {
        return [self::Takeaway, self::Counter, self::DineIn];
    }
}
