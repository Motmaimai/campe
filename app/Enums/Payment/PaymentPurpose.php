<?php

declare(strict_types=1);

namespace App\Enums\Payment;

use Filament\Support\Contracts\HasLabel;

/** Why a payment was taken. */
enum PaymentPurpose: string implements HasLabel
{
    /** Taken when the booking/order was placed (full amount). */
    case Initial = 'initial';
    /** The remaining balance of a stay folio, or part of it. */
    case Balance = 'balance';
    /** Recorded at the desk by staff. */
    case Desk = 'desk';

    public function getLabel(): string
    {
        return match ($this) {
            self::Initial => 'Thanh toán khi đặt',
            self::Balance => 'Thanh toán số còn thiếu',
            self::Desk => 'Thu tại quầy',
        };
    }
}
