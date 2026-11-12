<?php

declare(strict_types=1);

namespace App\Enums\Experience;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum SceneStatus: string implements HasColor, HasLabel
{
    case Draft = 'draft';
    case Published = 'published';

    public function getLabel(): string
    {
        return ['draft' => 'Bản nháp', 'published' => 'Đã xuất bản'][$this->value] ?? $this->value;
    }

    public function getColor(): string
    {
        return $this === self::Published ? 'success' : 'gray';
    }
}
