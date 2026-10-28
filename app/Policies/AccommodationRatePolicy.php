<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\User\Permission;
use App\Models\AccommodationRate;
use Illuminate\Database\Eloquent\Model;

final class AccommodationRatePolicy extends BranchScopedPolicy
{
    protected function permission(): Permission
    {
        return Permission::AccommodationManage;
    }

    protected function branchIdOf(Model $record): ?int
    {
        /** @var AccommodationRate $record */
        return $record->accommodationType?->branch_id;
    }
}
