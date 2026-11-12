<?php

declare(strict_types=1);

namespace App\Enums\Payment;

use Filament\Support\Contracts\HasLabel;

/** What the customer chooses. Each method is served by a gateway configured in config/campe.php. */
enum PaymentMethod: string implements HasLabel
{
    case PayAtBranch = 'pay_at_branch';
    case BankTransfer = 'bank_transfer';
    case VietQr = 'vietqr';
    case Online = 'online';

    public function getLabel(): string
    {
        return match ($this) {
            self::PayAtBranch => 'Pay at the branch',
            self::BankTransfer => 'Bank transfer',
            self::VietQr => 'VietQR',
            self::Online => 'Pay online',
        };
    }

    /** Staff may confirm receipt by hand (cash at the counter, a reconciled transfer). Card/wallet providers confirm themselves. */
    public function canBeRecordedByStaff(): bool
    {
        return $this !== self::Online;
    }

    /** @return list<self> methods paid by a transfer that may need reconciling against the bank statement */
    public static function transferMethods(): array
    {
        return [self::BankTransfer, self::VietQr];
    }

    /** Methods that require payment before a booking/order is confirmed. */
    public function requiresPrepayment(): bool
    {
        return $this !== self::PayAtBranch;
    }
}
