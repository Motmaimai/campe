<?php

declare(strict_types=1);

namespace App\Enums\Branch;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum BranchStatus: string implements HasColor, HasLabel
{
    /** Being prepared; not visible to the public. */
    case Draft = 'draft';
    /** Open and bookable. */
    case Active = 'active';
    /** Visible to the public with a closure notice; not bookable/orderable. */
    case TemporarilyClosed = 'temporarily_closed';
    /** Permanently closed; hidden from the public, history retained. */
    case Inactive = 'inactive';

    public function getLabel(): string
    {
        return match ($this) {
            self::Draft => 'Bản nháp',
            self::Active => 'Đang hoạt động',
            self::TemporarilyClosed => 'Tạm đóng cửa',
            self::Inactive => 'Ngừng hoạt động',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Draft => 'gray',
            self::Active => 'success',
            self::TemporarilyClosed => 'warning',
            self::Inactive => 'danger',
        };
    }

    public function isPubliclyVisible(): bool
    {
        return in_array($this, [self::Active, self::TemporarilyClosed], true);
    }

    public function acceptsBusiness(): bool
    {
        return $this === self::Active;
    }

    /** @return list<self> */
    public static function publicCases(): array
    {
        return [self::Active, self::TemporarilyClosed];
    }
}
