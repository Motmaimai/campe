<?php

declare(strict_types=1);

namespace App\Enums\Payment;

use App\Support\Money;
use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/** Payment standing of a reservation folio or an order, derived from captured payments. */
enum BalanceStatus: string implements HasColor, HasLabel
{
    case Unpaid = 'unpaid';
    case Partial = 'partial';
    case Paid = 'paid';
    case Refunded = 'refunded';

    public static function fromAmounts(Money $total, Money $paid, bool $anyRefund = false): self
    {
        if ($anyRefund && $paid->isZero()) {
            return self::Refunded;
        }

        if ($paid->isZero() && ! $total->isZero()) {
            return self::Unpaid;
        }

        return $paid->greaterThan($total) || $paid->equals($total) ? self::Paid : self::Partial;
    }

    public function getLabel(): string
    {
        return match ($this) {
            self::Unpaid => 'Chờ thanh toán',
            self::Partial => 'Thanh toán một phần',
            self::Paid => 'Đã thanh toán',
            self::Refunded => 'Đã hoàn tiền',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Unpaid => 'warning',
            self::Partial => 'info',
            self::Paid => 'success',
            self::Refunded => 'gray',
        };
    }
}
