<?php

declare(strict_types=1);

namespace App\Enums\Promotion;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * One use of a promotion by a reservation or order.
 *
 *   applied ─► released   (the booking/order was cancelled, rejected or expired)
 */
enum RedemptionStatus: string implements HasColor, HasLabel
{
    case Applied = 'applied';
    case Released = 'released';

    /** @return list<self> */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Applied => [self::Released],
            self::Released => [],
        };
    }

    public function canTransitionTo(self $target): bool
    {
        return in_array($target, $this->allowedTransitions(), true);
    }

    public function getLabel(): string
    {
        return match ($this) {
            self::Applied => 'Đã dùng',
            self::Released => 'Đã hoàn lượt',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Applied => 'success',
            self::Released => 'gray',
        };
    }
}
