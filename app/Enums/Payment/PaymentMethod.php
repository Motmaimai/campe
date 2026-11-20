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
    /** Drink orders of an in-house guest, settled with the stay at check-out. */
    case ChargeToStay = 'charge_to_stay';

    /** Cash taken at the POS counter (never offered online). */
    case Cash = 'cash';

    public function getLabel(): string
    {
        return match ($this) {
            self::PayAtBranch => 'Thanh toán tại điểm đến',
            self::BankTransfer => 'Chuyển khoản ngân hàng',
            self::VietQr => 'Quét mã VietQR',
            self::Online => 'Thanh toán trực tuyến',
            self::ChargeToStay => 'Ghi vào hóa đơn lưu trú',
            self::Cash => 'Tiền mặt',
        };
    }

    /** Staff may confirm receipt by hand (cash at the counter, a reconciled transfer). Card/wallet providers confirm themselves. */
    public function canBeRecordedByStaff(): bool
    {
        return ! in_array($this, [self::Online, self::ChargeToStay], true);
    }

    /** @return list<self> methods paid by a transfer that may need reconciling against the bank statement */
    public static function transferMethods(): array
    {
        return [self::BankTransfer, self::VietQr];
    }

    /** Methods that require payment before a booking/order is confirmed. */
    public function requiresPrepayment(): bool
    {
        return ! in_array($this, [self::PayAtBranch, self::ChargeToStay, self::Cash], true);
    }
}
