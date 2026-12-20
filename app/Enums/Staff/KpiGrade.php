<?php

declare(strict_types=1);

namespace App\Enums\Staff;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum KpiGrade: string implements HasColor, HasLabel
{
    case A = 'A';
    case B = 'B';
    case C = 'C';
    case D = 'D';

    public static function fromScore(float $score): self
    {
        return match (true) {
            $score >= 90 => self::A,
            $score >= 75 => self::B,
            $score >= 60 => self::C,
            default => self::D,
        };
    }

    public function getLabel(): string
    {
        return match ($this) {
            self::A => 'Xuất sắc',
            self::B => 'Tốt',
            self::C => 'Đạt',
            self::D => 'Cần cải thiện',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::A => 'success',
            self::B => 'info',
            self::C => 'warning',
            self::D => 'danger',
        };
    }
}
