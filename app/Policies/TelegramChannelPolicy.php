<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\User\Permission;
use App\Models\TelegramChannel;
use App\Models\User;

/** Telegram channels hold bot tokens: Super Admin only. */
final class TelegramChannelPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission(Permission::SettingsManage);
    }

    public function view(User $user, TelegramChannel $channel): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user, TelegramChannel $channel): bool
    {
        return $this->viewAny($user);
    }

    public function delete(User $user, TelegramChannel $channel): bool
    {
        return $this->viewAny($user);
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
