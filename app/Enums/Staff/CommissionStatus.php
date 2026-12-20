<?php

declare(strict_types=1);

namespace App\Enums\Staff;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 *   pending ──► approved ──► paid
 *      │            │
 *      └──► rejected ◄┘
 *
 * pending: booking not yet stayed (or awaiting the manager).
 * approved: guest checked out and the manager accepted it; owed to the staff member.
 */
enum CommissionStatus: string implements HasColor, HasLabel
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Paid = 'paid';

    /** @return list<self> */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Pending => [self::Approved, self::Rejected],
            self::Approved => [self::Paid, self::Rejected],
            self::Rejected, self::Paid => [],
        };
    }

    public function canTransitionTo(self $target): bool
    {
        return in_array($target, $this->allowedTransitions(), true);
    }

    /** Statuses that still count toward the staff member's results. @return list<self> */
    public static function countingCases(): array
    {
        return [self::Pending, self::Approved, self::Paid];
    }

    public function getLabel(): string
    {
        return match ($this) {
            self::Pending => 'Chờ duyệt',
            self::Approved => 'Đã duyệt, chờ chi',
            self::Rejected => 'Không hợp lệ',
            self::Paid => 'Đã chi',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Pending => 'warning',
            self::Approved => 'info',
            self::Rejected => 'danger',
            self::Paid => 'success',
        };
    }
}
