<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\User\Permission;
use App\Models\Commission;
use App\Models\User;

/** Managers see and decide commissions of their branches; changes go through ReferralService only. */
final class CommissionPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission(Permission::StaffPerformanceManage);
    }

    public function view(User $user, Commission $commission): bool
    {
        return $this->viewAny($user) && $user->canAccessBranch($commission->branch_id);
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, Commission $commission): bool
    {
        return false;
    }

    public function decide(User $user, Commission $commission): bool
    {
        return $this->view($user, $commission) && $commission->user_id !== $user->id;
    }

    public function delete(User $user, Commission $commission): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
