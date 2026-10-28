<?php

declare(strict_types=1);

namespace App\Filament\Support;

use Illuminate\Database\Eloquent\Builder;

/**
 * Applies the model's forUserScope() to every resource query, so records of
 * other branches are invisible (404) on list, view, edit and actions.
 */
trait ScopedToUserBranches
{
    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery();
        $user = auth()->user();

        return $user === null ? $query->whereRaw('1 = 0') : $query->forUserScope($user);
    }
}
