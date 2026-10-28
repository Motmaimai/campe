<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\User\Permission;
use App\Models\Branch;
use App\Models\User;

final class BranchPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission(Permission::BranchesManage) || $user->hasPermission(Permission::BranchesUpdate);
    }

    public function view(User $user, Branch $branch): bool
    {
        return $this->viewAny($user) && $user->canAccessBranch($branch);
    }

    public function create(User $user): bool
    {
        return $user->hasPermission(Permission::BranchesManage);
    }

    public function update(User $user, Branch $branch): bool
    {
        return $user->hasPermission(Permission::BranchesUpdate) && $user->canAccessBranch($branch);
    }

    public function changeStatus(User $user, Branch $branch): bool
    {
        return $user->hasPermission(Permission::BranchesManage);
    }

    /** Branches carry financial history; they are deactivated, never deleted. */
    public function delete(User $user, Branch $branch): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
