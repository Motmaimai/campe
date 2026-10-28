<?php

declare(strict_types=1);

namespace App\Enums\Menu;

use Filament\Support\Contracts\HasLabel;

enum ModifierSelection: string implements HasLabel
{
    case Single = 'single';
    case Multiple = 'multiple';

    public function getLabel(): string
    {
        return match ($this) {
            self::Single => 'Choose one',
            self::Multiple => 'Choose any',
        };
    }
}
