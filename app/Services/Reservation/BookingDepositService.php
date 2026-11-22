<?php

declare(strict_types=1);

namespace App\Services\Reservation;

use App\Support\Money;

final class BookingDepositService
{
    public function quote(Money $total, array $rules): ?Money
    {
        if (isset($rules['deposit_fixed'])) {
            $fixed = Money::of($rules['deposit_fixed'], $total->currency);

            return $fixed->greaterThan($total) ? $total : $fixed;
        }

        if (isset($rules['deposit_percent'])) {
            // Round the required deposit up to a whole đồng for bank transfers.
            $amount = intdiv($total->minor * $rules['deposit_percent'] + 9999, 10000);
            $deposit = Money::of($amount, $total->currency);

            return $deposit->greaterThan($total) ? $total : $deposit;
        }

        return null;
    }
}
