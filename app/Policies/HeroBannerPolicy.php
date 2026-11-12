<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\User\Permission;
use App\Models\HeroBanner;
use App\Models\User;

/** Homepage banners are platform content: Super Admin only. */
final class HeroBannerPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission(Permission::SettingsManage);
    }

    public function view(User $user, HeroBanner $banner): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user, HeroBanner $banner): bool
    {
        return $this->viewAny($user);
    }

    public function delete(User $user, HeroBanner $banner): bool
    {
        return $this->viewAny($user);
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }

    public function reorder(User $user): bool
    {
        return $this->viewAny($user);
    }
}
