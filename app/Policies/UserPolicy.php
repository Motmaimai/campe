<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\User\Permission;
use App\Enums\User\UserRole;
use App\Models\User;

final class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission(Permission::UsersManage) || $user->hasPermission(Permission::StaffManage);
    }

    public function view(User $user, User $target): bool
    {
        if ($user->hasPermission(Permission::UsersManage)) {
            return true;
        }

        return $user->hasPermission(Permission::StaffManage)
            && $target->role === UserRole::BranchStaff
            && array_intersect($target->accessibleBranchIds(), $user->accessibleBranchIds()) !== [];
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    /** Profile edits (name/phone). Role/branch changes go through BranchStaffService. */
    public function update(User $user, User $target): bool
    {
        return $this->view($user, $target);
    }

    public function assignRole(User $user, User $target): bool
    {
        return ! $target->is($user) && $this->view($user, $target);
    }

    public function delete(User $user, User $target): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
