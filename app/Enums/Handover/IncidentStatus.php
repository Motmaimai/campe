<?php

declare(strict_types=1);

namespace App\Enums\Handover;

use Filament\Support\Contracts\HasLabel;

/** Incident lifecycle. Nothing is charged automatically; Charged needs handover.resolve. */
enum IncidentStatus: string implements HasLabel
{
    case Open = 'open';
    case Acknowledged = 'acknowledged';
    case Disputed = 'disputed';
    case ResolvedNoCharge = 'resolved_no_charge';
    case Charged = 'charged';

    public function getLabel(): string
    {
        return match ($this) {
            self::Open => 'Chờ xử lý',
            self::Acknowledged => 'Khách xác nhận',
            self::Disputed => 'Khách không đồng ý',
            self::ResolvedNoCharge => 'Đã xử lý, không tính phí',
            self::Charged => 'Đã ghi phí vào folio',
        };
    }

    public function isOpen(): bool
    {
        return in_array($this, [self::Open, self::Acknowledged, self::Disputed], true);
    }
}
