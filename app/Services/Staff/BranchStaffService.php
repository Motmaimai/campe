<?php

declare(strict_types=1);

namespace App\Services\Staff;

use App\Enums\User\Permission;
use App\Enums\User\UserRole;
use App\Exceptions\Domain\InvalidAssignment;
use App\Models\Branch;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/**
 * The only place where roles and branch memberships change. Guards against
 * privilege escalation: actors can assign only roles in their
 * UserRole::assignableRoles(), only on branches they control, never to themselves.
 */
final class BranchStaffService
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * Create a new admin-side user. Branch Admins may only create Branch Staff for their own branch.
     *
     * @param  array{name:string, email:string, phone?:?string, password:string}  $attributes
     */
    public function createMember(User $actor, array $attributes, UserRole $role, ?Branch $branch): User
    {
        $this->authorizeAssignment($actor, null, $role, $branch);

        return DB::transaction(function () use ($actor, $attributes, $role, $branch): User {
            $user = new User;
            $user->fill($attributes);
            $user->role = $role;
            $user->is_active = true;
            $user->save();

            if ($branch !== null && $role->isBranchScoped()) {
                $this->attach($actor, $user, $branch);
            }

            $this->audit->log('user.created', $user, ['role' => $role->value, 'branch_id' => $branch?->id], $actor, $branch?->id);

            return $user;
        });
    }

    /**
     * Change a user's role and (for branch roles) their branch. Removes memberships
     * when the new role is not branch-scoped.
     */
    public function assign(User $actor, User $target, UserRole $role, ?Branch $branch): User
    {
        $this->authorizeAssignment($actor, $target, $role, $branch);

        return DB::transaction(function () use ($actor, $target, $role, $branch): User {
            $before = ['role' => $target->role->value, 'branch_ids' => $target->accessibleBranchIds()];

            $target->role = $role;
            $target->save();

            if ($role->isBranchScoped()) {
                $this->attach($actor, $target, $branch);
            } else {
                $target->branches()->detach();
            }

            $target->flushBranchCache();

            $this->audit->log('user.role_assigned', $target, [
                'before' => $before,
                'after' => ['role' => $role->value, 'branch_ids' => $target->accessibleBranchIds()],
            ], $actor, $branch?->id);

            return $target;
        });
    }

    public function setActive(User $actor, User $target, bool $active): void
    {
        $this->authorizeAssignment($actor, $target, $target->role, $target->primaryBranch());

        $target->is_active = $active;
        $target->save();

        $this->audit->log($active ? 'user.activated' : 'user.deactivated', $target, [], $actor);
    }

    private function attach(User $actor, User $user, ?Branch $branch): void
    {
        if ($branch === null) {
            throw new InvalidAssignment('Branch Admins and Staff must be assigned to a branch.');
        }

        if (config('campe.staff.single_branch')) {
            $user->branches()->sync([$branch->id => ['assigned_by' => $actor->id]]);
        } else {
            $user->branches()->syncWithoutDetaching([$branch->id => ['assigned_by' => $actor->id]]);
        }

        $user->flushBranchCache();
    }

    private function authorizeAssignment(User $actor, ?User $target, UserRole $role, ?Branch $branch): void
    {
        if ($target !== null && $target->is($actor)) {
            throw new InvalidAssignment('You cannot change your own role, branch or status.');
        }

        if (! in_array($role, $actor->role->assignableRoles(), true)) {
            throw new AuthorizationException('You may not assign this role.');
        }

        if ($actor->isSuperAdmin() && $actor->hasPermission(Permission::UsersManage)) {
            return;
        }

        // Branch Admin: only staff, only on their own branch, only for users already in their branch or new users.
        if (! $actor->hasPermission(Permission::StaffManage) || $branch === null || ! $actor->canAccessBranch($branch)) {
            throw new AuthorizationException('You may only manage staff of your own branch.');
        }

        if ($target !== null) {
            $sharesBranch = array_intersect($target->accessibleBranchIds(), $actor->accessibleBranchIds()) !== [];

            if ($target->role !== UserRole::BranchStaff || ! $sharesBranch) {
                throw new AuthorizationException('You may only manage staff of your own branch.');
            }
        }
    }
}
