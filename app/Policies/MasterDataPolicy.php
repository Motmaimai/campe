<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\User\Permission;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/** Provinces, amenities, menu categories: Super Admin only. */
abstract class MasterDataPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission(Permission::MasterDataManage);
    }

    public function view(User $user, Model $record): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user, Model $record): bool
    {
        return $this->viewAny($user);
    }

    public function delete(User $user, Model $record): bool
    {
        return $this->viewAny($user);
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
