<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\User\Permission;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

final class AccommodationTypePolicy extends BranchScopedPolicy
{
    protected function permission(): Permission
    {
        return Permission::AccommodationManage;
    }

    /** Types are referenced by reservations; set them inactive instead. */
    public function delete(User $user, Model $record): bool
    {
        return false;
    }
}
