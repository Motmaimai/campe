<?php

declare(strict_types=1);

namespace App\Enums\Reservation;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Reservation lifecycle.
 *
 *   pending_payment ──► confirmed ──► checked_in ──► checked_out
 *        │   │              │  │
 *        │   └► expired      │  └► no_show
 *        └────► cancelled ◄──┘
 *
 * pending_payment holds inventory only until hold_expires_at.
 */
enum ReservationStatus: string implements HasColor, HasLabel
{
    case PendingPayment = 'pending_payment';
    case Confirmed = 'confirmed';
    case CheckedIn = 'checked_in';
    case CheckedOut = 'checked_out';
    case Cancelled = 'cancelled';
    case Expired = 'expired';
    case NoShow = 'no_show';

    /** @return list<self> */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::PendingPayment => [self::Confirmed, self::Cancelled, self::Expired],
            self::Confirmed => [self::CheckedIn, self::Cancelled, self::NoShow],
            self::CheckedIn => [self::CheckedOut],
            self::CheckedOut, self::Cancelled, self::Expired, self::NoShow => [],
        };
    }

    public function canTransitionTo(self $target): bool
    {
        return in_array($target, $this->allowedTransitions(), true);
    }

    public function isTerminal(): bool
    {
        return $this->allowedTransitions() === [];
    }

    /**
     * Statuses that may occupy inventory. PendingPayment only occupies while
     * its hold has not expired; callers must apply that condition too.
     *
     * @return list<self>
     */
    public static function occupyingCases(): array
    {
        return [self::PendingPayment, self::Confirmed, self::CheckedIn];
    }

    public function getLabel(): string
    {
        return match ($this) {
            self::PendingPayment => 'Chờ thanh toán',
            self::Confirmed => 'Đã xác nhận',
            self::CheckedIn => 'Đã nhận phòng',
            self::CheckedOut => 'Đã trả phòng',
            self::Cancelled => 'Đã hủy',
            self::Expired => 'Hết hạn giữ chỗ',
            self::NoShow => 'Không đến',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::PendingPayment => 'warning',
            self::Confirmed => 'success',
            self::CheckedIn => 'info',
            self::CheckedOut => 'gray',
            self::Cancelled, self::Expired, self::NoShow => 'danger',
        };
    }
}
