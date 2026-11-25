<?php

declare(strict_types=1);

namespace App\Filament\Support;

use Filament\Forms\Components\Select;
use Filament\Tables\Filters\SelectFilter;

final class BranchPickerFilter extends SelectFilter
{
    public function getFormField(): Select
    {
        return parent::getFormField()->view('filament.forms.branch-picker')
            ->placeholder('Tất cả chi nhánh được phép xem');
    }
}
