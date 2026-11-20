<?php

declare(strict_types=1);

namespace App\Enums\Handover;

use Filament\Support\Contracts\HasLabel;

/** Condition of an inventoried item. */
enum ItemCondition: string implements HasLabel
{
    case Good = 'good';
    case Used = 'used';
    case MinorDamage = 'minor_damage';
    case MajorDamage = 'major_damage';
    case Missing = 'missing';
    case NotApplicable = 'not_applicable';

    public function getLabel(): string
    {
        return match ($this) {
            self::Good => 'Tốt',
            self::Used => 'Đã qua sử dụng',
            self::MinorDamage => 'Hư hỏng nhẹ',
            self::MajorDamage => 'Hư hỏng nặng',
            self::Missing => 'Thiếu',
            self::NotApplicable => 'Không áp dụng',
        };
    }

    /** Damaged or missing: worth an incident when it was not so on arrival. */
    public function isProblem(): bool
    {
        return in_array($this, [self::MinorDamage, self::MajorDamage, self::Missing], true);
    }
}
