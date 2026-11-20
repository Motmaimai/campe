<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Branch;
use App\Models\User;

/**
 * The branch a staff member is working at in /staff. Taken from ?branch=
 * (validated) or the session, else the user's only branch. Always passes
 * through BranchScope::resolve, so a forged id is refused.
 */
final class StaffBranch
{
    private const SESSION_KEY = 'staff.branch_id';

    public static function current(User $user, int|string|null $requested = null): Branch
    {
        $requested ??= request()->query('branch');
        $id = $requested !== null && $requested !== '' ? $requested : session(self::SESSION_KEY);

        if ($id !== null && ! $user->canAccessBranch((int) $id)) {
            $id = $requested !== null && $requested !== '' ? $id : null; // stale session value: fall back
        }

        $branch = $id === null && ! BranchScope::isSingleBranch($user)
            ? self::firstAccessible($user)
            : BranchScope::resolve($user, $id);

        session([self::SESSION_KEY => $branch->id]);

        return $branch;
    }

    private static function firstAccessible(User $user): Branch
    {
        $ids = $user->accessibleBranchIds();

        return BranchScope::resolve($user, $ids[0] ?? Branch::query()->publiclyVisible()->orderBy('name')->value('id')
            ?? Branch::query()->orderBy('name')->value('id'));
    }
}
