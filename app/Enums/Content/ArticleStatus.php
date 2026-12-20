<?php

declare(strict_types=1);

namespace App\Enums\Content;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Article lifecycle.
 *
 *   draft ─► scheduled ─► (goes live by itself at published_at)
 *     │  ▲      │
 *     ▼  │      ▼
 *   published ─► archived ─► draft
 *
 * A scheduled article is public once `published_at` has passed, so going live
 * never depends on the scheduler running.
 */
enum ArticleStatus: string implements HasColor, HasLabel
{
    case Draft = 'draft';
    case Scheduled = 'scheduled';
    case Published = 'published';
    case Archived = 'archived';

    /** @return list<self> */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Draft => [self::Scheduled, self::Published],
            self::Scheduled => [self::Draft, self::Published],
            self::Published => [self::Draft, self::Archived],
            self::Archived => [self::Draft],
        };
    }

    public function canTransitionTo(self $target): bool
    {
        return $target === $this || in_array($target, $this->allowedTransitions(), true);
    }

    /** @return list<self> statuses that are public once published_at has passed */
    public static function liveCases(): array
    {
        return [self::Scheduled, self::Published];
    }

    public function getLabel(): string
    {
        return match ($this) {
            self::Draft => 'Bản nháp',
            self::Scheduled => 'Đã lên lịch',
            self::Published => 'Đã xuất bản',
            self::Archived => 'Lưu trữ',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Draft => 'gray',
            self::Scheduled => 'info',
            self::Published => 'success',
            self::Archived => 'warning',
        };
    }
}
