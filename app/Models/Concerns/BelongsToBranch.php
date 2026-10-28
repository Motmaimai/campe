<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use App\Models\Branch;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * For models with a direct `branch_id` column. `forUserScope()` is the
 * single query-level tenant filter used by Filament resources and Services.
 */
trait BelongsToBranch
{
    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function scopeForUserScope(Builder $query, User $user): void
    {
        if ($user->isSuperAdmin()) {
            return;
        }

        $query->whereIn($query->qualifyColumn('branch_id'), $user->accessibleBranchIds());
    }
}
