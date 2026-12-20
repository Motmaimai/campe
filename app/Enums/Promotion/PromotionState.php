<?php

declare(strict_types=1);

namespace App\Enums\Promotion;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/** Derived display state of a promotion (never stored). */
enum PromotionState: string implements HasColor, HasLabel
{
    case Running = 'running';
    case Scheduled = 'scheduled';
    case Ended = 'ended';
    case Exhausted = 'exhausted';
    case Paused = 'paused';

    public function getLabel(): string
    {
        return match ($this) {
            self::Running => 'Đang chạy',
            self::Scheduled => 'Đã lên lịch',
            self::Ended => 'Đã kết thúc',
            self::Exhausted => 'Hết lượt',
            self::Paused => 'Tạm dừng',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Running => 'success',
            self::Scheduled => 'info',
            self::Exhausted => 'warning',
            self::Ended, self::Paused => 'gray',
        };
    }
}
