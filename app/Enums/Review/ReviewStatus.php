<?php

declare(strict_types=1);

namespace App\Enums\Review;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum ReviewStatus: string implements HasColor, HasLabel
{
    case Pending = 'pending';
    case Published = 'published';
    case Rejected = 'rejected';

    public function getLabel(): string
    {
        return ['pending' => 'Chờ duyệt', 'published' => 'Đã đăng', 'rejected' => 'Bị từ chối'][$this->value] ?? $this->value;
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Pending => 'warning',
            self::Published => 'success',
            self::Rejected => 'danger',
        };
    }
}
