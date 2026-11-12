<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\User\Permission;
use App\Models\TelegramMessage;
use App\Models\User;

/** Super Admins see every delivery; Branch Admins those of their branches (query is scoped too). */
final class TelegramMessagePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission(Permission::SettingsManage) || $user->hasPermission(Permission::ReservationsManage);
    }

    public function view(User $user, TelegramMessage $log): bool
    {
        return $user->hasPermission(Permission::SettingsManage)
            || ($log->branch_id !== null && $user->hasPermission(Permission::ReservationsManage) && $user->canAccessBranch($log->branch_id));
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, TelegramMessage $log): bool
    {
        return false;
    }

    public function delete(User $user, TelegramMessage $log): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
