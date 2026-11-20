<?php

declare(strict_types=1);

namespace App\Enums\Handover;

use Filament\Support\Contracts\HasLabel;

/** Lifecycle of a handover. Content is frozen from AwaitingSignatures on; Completed/Disputed are immutable. */
enum HandoverStatus: string implements HasLabel
{
    case Draft = 'draft';
    case AwaitingSignatures = 'awaiting_signatures';
    case Completed = 'completed';
    case Disputed = 'disputed';

    public function getLabel(): string
    {
        return match ($this) {
            self::Draft => 'Đang kiểm tra',
            self::AwaitingSignatures => 'Chờ ký',
            self::Completed => 'Đã ký hoàn tất',
            self::Disputed => 'Có tranh chấp',
        };
    }

    /** @return list<self> */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Draft => [self::AwaitingSignatures],
            self::AwaitingSignatures => [self::Draft, self::Completed, self::Disputed],
            self::Completed, self::Disputed => [],
        };
    }

    public function canTransitionTo(self $target): bool
    {
        return in_array($target, $this->allowedTransitions(), true);
    }

    public function isFinal(): bool
    {
        return in_array($this, [self::Completed, self::Disputed], true);
    }
}
