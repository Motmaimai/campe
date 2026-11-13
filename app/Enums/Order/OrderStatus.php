<?php

declare(strict_types=1);

namespace App\Enums\Order;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Beverage order lifecycle.
 *
 *   awaiting_payment ─► pending ─► confirmed ─► preparing ─► ready ─► completed
 *          │              │  │         │            │          │
 *          └─► cancelled ◄┘  └► rejected└──────► cancelled ◄────┘
 *
 * awaiting_payment exists only for online payment; pay-at-branch orders start at pending.
 */
enum OrderStatus: string implements HasColor, HasLabel
{
    case AwaitingPayment = 'awaiting_payment';
    case Pending = 'pending';
    case Confirmed = 'confirmed';
    case Preparing = 'preparing';
    case Ready = 'ready';
    case Completed = 'completed';
    case Cancelled = 'cancelled';
    case Rejected = 'rejected';

    /** @return list<self> */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::AwaitingPayment => [self::Pending, self::Cancelled],
            self::Pending => [self::Confirmed, self::Rejected, self::Cancelled],
            self::Confirmed => [self::Preparing, self::Cancelled],
            self::Preparing => [self::Ready, self::Cancelled],
            self::Ready => [self::Completed, self::Cancelled],
            self::Completed, self::Cancelled, self::Rejected => [],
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

    public function customerCanCancel(): bool
    {
        return in_array($this, [self::AwaitingPayment, self::Pending], true);
    }

    /** The forward step staff take next, if any. */
    public function nextFulfilmentStep(): ?self
    {
        return match ($this) {
            self::Pending => self::Confirmed,
            self::Confirmed => self::Preparing,
            self::Preparing => self::Ready,
            self::Ready => self::Completed,
            default => null,
        };
    }

    /** @return list<self> Orders that count toward sales figures. */
    public static function salesCases(): array
    {
        return [self::Pending, self::Confirmed, self::Preparing, self::Ready, self::Completed];
    }

    /** @return list<self> Orders the branch still has to act on. */
    public static function openCases(): array
    {
        return [self::Pending, self::Confirmed, self::Preparing, self::Ready];
    }

    public function getLabel(): string
    {
        return match ($this) {
            self::AwaitingPayment => 'Chờ thanh toán',
            self::Pending => 'Chờ xác nhận',
            self::Confirmed => 'Đã xác nhận',
            self::Preparing => 'Đang chuẩn bị',
            self::Ready => 'Sẵn sàng phục vụ',
            self::Completed => 'Hoàn thành',
            self::Cancelled => 'Đã hủy',
            self::Rejected => 'Bị từ chối',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::AwaitingPayment, self::Pending => 'warning',
            self::Confirmed, self::Preparing => 'info',
            self::Ready, self::Completed => 'success',
            self::Cancelled, self::Rejected => 'danger',
        };
    }
}
