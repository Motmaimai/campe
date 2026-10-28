<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\User\Permission;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Shared rules for simple branch-owned records (images, menu items, scenes,
 * accommodation types): one permission + branch scope of the record.
 */
abstract class BranchScopedPolicy
{
    abstract protected function permission(): Permission;

    protected function branchIdOf(Model $record): ?int
    {
        $id = $record->getAttribute('branch_id');

        return $id === null ? null : (int) $id;
    }

    public function viewAny(User $user): bool
    {
        return $user->hasPermission($this->permission());
    }

    public function view(User $user, Model $record): bool
    {
        return $user->hasPermission($this->permission()) && $user->canAccessBranch($this->branchIdOf($record));
    }

    public function create(User $user): bool
    {
        return $user->hasPermission($this->permission());
    }

    public function update(User $user, Model $record): bool
    {
        return $this->view($user, $record);
    }

    public function delete(User $user, Model $record): bool
    {
        return $this->view($user, $record);
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
