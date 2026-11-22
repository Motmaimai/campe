<?php

declare(strict_types=1);

namespace App\Enums\Payment;

use Filament\Support\Contracts\HasLabel;

enum SepayEventResult: string implements HasLabel
{
    case Matched = 'matched';
    case AmountMismatch = 'amount_mismatch';
    case Duplicate = 'duplicate';
    case Late = 'late';
    case Unmatched = 'unmatched';
    case Ignored = 'ignored';
    case Review = 'review';

    public function getLabel(): string
    {
        return match ($this) {
            self::Matched => 'Đã khớp',
            self::AmountMismatch => 'Sai số tiền',
            self::Duplicate => 'Chuyển thêm / trùng mã',
            self::Late => 'Giao dịch đến muộn',
            self::Unmatched => 'Chưa tìm thấy thanh toán',
            self::Ignored => 'Ngoài luồng tự động',
            self::Review => 'Cần đối chiếu',
        };
    }
}
