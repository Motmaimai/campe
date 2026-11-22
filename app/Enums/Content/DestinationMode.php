<?php

declare(strict_types=1);

namespace App\Enums\Content;

use Filament\Support\Contracts\HasLabel;

enum DestinationMode: string implements HasLabel
{
    case Auto = 'auto';
    case Single = 'single';
    case Multi = 'multi';
    case Empty = 'empty';

    public function getLabel(): string
    {
        return match ($this) {
            self::Auto => 'Tự động',
            self::Single => 'Một cơ sở',
            self::Multi => 'Danh sách cơ sở',
            self::Empty => 'Trang trống',
        };
    }
}
