<?php

declare(strict_types=1);

namespace App\Filament\Support;

use Filament\Forms\Components\Select;

final class BranchPicker extends Select
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->view('filament.forms.branch-picker');
    }
}
