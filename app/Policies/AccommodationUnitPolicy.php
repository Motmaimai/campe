<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\User\Permission;
use App\Models\AccommodationUnit;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

final class AccommodationUnitPolicy extends BranchScopedPolicy
{
    protected function permission(): Permission
    {
        return Permission::AccommodationManage;
    }

    protected function branchIdOf(Model $record): ?int
    {
        /** @var AccommodationUnit $record */
        return $record->accommodationType?->branch_id;
    }

    /** Units may have reservation history; retire them instead. */
    public function delete(User $user, Model $record): bool
    {
        return false;
    }
}
