<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Branch;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;

/** Helpers for presenting and validating branch choices in admin forms. */
final class BranchScope
{
    /** @return array<int, string> id => name of branches the user may act on */
    public static function options(User $user): array
    {
        return Branch::query()->forUserScope($user)->orderBy('name')->pluck('name', 'id')->all();
    }

    public static function isSingleBranch(User $user): bool
    {
        return ! $user->isSuperAdmin() && count($user->accessibleBranchIds()) === 1;
    }

    public static function defaultBranchId(User $user): ?int
    {
        return self::isSingleBranch($user) ? $user->accessibleBranchIds()[0] : null;
    }

    /**
     * Resolve a submitted branch id, refusing anything outside the user's scope.
     * Never trust a branch_id coming from a form, URL or Livewire state.
     */
    public static function resolve(User $user, int|string|null $branchId): Branch
    {
        $branchId = $branchId === null || $branchId === '' ? self::defaultBranchId($user) : (int) $branchId;

        if ($branchId === null || ! $user->canAccessBranch($branchId)) {
            throw new AuthorizationException('You may not act on this branch.');
        }

        return Branch::query()->findOrFail($branchId);
    }
}
