<?php

declare(strict_types=1);

namespace App\Enums\Staff;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * draft ──► finalized. A finalized scorecard is a frozen snapshot of the month.
 */
enum KpiScorecardStatus: string implements HasColor, HasLabel
{
    case Draft = 'draft';
    case Finalized = 'finalized';

    public function canTransitionTo(self $target): bool
    {
        return $this === self::Draft && $target === self::Finalized;
    }

    public function getLabel(): string
    {
        return match ($this) {
            self::Draft => 'Tạm tính',
            self::Finalized => 'Đã chốt',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Draft => 'gray',
            self::Finalized => 'success',
        };
    }
}
