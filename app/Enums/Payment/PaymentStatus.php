<?php

declare(strict_types=1);

namespace App\Enums\Payment;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * State of one payment attempt. A retry after failure creates a new Payment row.
 *
 *   pending ─► succeeded ─► partially_refunded ─► refunded
 *      │            └──────────────────────────────►┘
 *      ├► failed
 *      ├► cancelled
 *      └► expired
 */
enum PaymentStatus: string implements HasColor, HasLabel
{
    case Pending = 'pending';
    case Succeeded = 'succeeded';
    case Failed = 'failed';
    case Cancelled = 'cancelled';
    case Expired = 'expired';
    case PartiallyRefunded = 'partially_refunded';
    case Refunded = 'refunded';

    /** @return list<self> */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Pending => [self::Succeeded, self::Failed, self::Cancelled, self::Expired],
            self::Succeeded => [self::PartiallyRefunded, self::Refunded],
            self::PartiallyRefunded => [self::PartiallyRefunded, self::Refunded],
            self::Failed, self::Cancelled, self::Expired, self::Refunded => [],
        };
    }

    public function canTransitionTo(self $target): bool
    {
        return in_array($target, $this->allowedTransitions(), true);
    }

    /** @return list<self> Payments whose money was actually captured. */
    public static function capturedCases(): array
    {
        return [self::Succeeded, self::PartiallyRefunded, self::Refunded];
    }

    public function getLabel(): string
    {
        return match ($this) {
            self::Pending => 'Chờ thanh toán',
            self::Succeeded => 'Đã thanh toán',
            self::Failed => 'Thất bại',
            self::Cancelled => 'Đã hủy',
            self::Expired => 'Hết hạn',
            self::PartiallyRefunded => 'Hoàn tiền một phần',
            self::Refunded => 'Đã hoàn tiền',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Pending => 'warning',
            self::Succeeded => 'success',
            self::PartiallyRefunded, self::Refunded => 'info',
            self::Failed, self::Cancelled, self::Expired => 'danger',
        };
    }
}
