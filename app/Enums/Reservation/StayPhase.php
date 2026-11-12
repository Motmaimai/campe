<?php

declare(strict_types=1);

namespace App\Enums\Reservation;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Where a guest is in their trip, derived from the reservation status, the
 * branch's business date and online check-in/check-out requests. Not stored.
 */
enum StayPhase: string implements HasColor, HasLabel
{
    case AwaitingPayment = 'awaiting_payment';
    case Upcoming = 'upcoming';
    case AwaitingCheckIn = 'awaiting_check_in';
    case InHouse = 'in_house';
    case AwaitingCheckOut = 'awaiting_check_out';
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    public function getLabel(): string
    {
        return match ($this) {
            self::AwaitingPayment => 'Chờ thanh toán',
            self::Upcoming => 'Đã xác nhận',
            self::AwaitingCheckIn => 'Chờ nhận phòng',
            self::InHouse => 'Đang lưu trú',
            self::AwaitingCheckOut => 'Chờ trả phòng',
            self::Completed => 'Đã hoàn thành',
            self::Cancelled => 'Đã hủy',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::AwaitingPayment, self::AwaitingCheckIn, self::AwaitingCheckOut => 'warning',
            self::Upcoming => 'info',
            self::InHouse, self::Completed => 'success',
            self::Cancelled => 'danger',
        };
    }
}
