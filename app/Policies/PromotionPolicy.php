<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\User\Permission;
use App\Models\Promotion;
use App\Models\User;
use App\Services\Promotion\PromotionManager;

/**
 * Branch Admins run their branches' promotions and can see (not edit) the
 * platform-wide ones; Super Admin manages all. Usage counters are never edited.
 */
final class PromotionPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission(Permission::PromotionsManage);
    }

    public function view(User $user, Promotion $promotion): bool
    {
        return $user->hasPermission(Permission::PromotionsManage)
            && ($promotion->branch_id === null || $user->canAccessBranch($promotion->branch_id));
    }

    public function create(User $user): bool
    {
        return $user->hasPermission(Permission::PromotionsManage);
    }

    public function update(User $user, Promotion $promotion): bool
    {
        return app(PromotionManager::class)->canManage($user, $promotion);
    }

    public function delete(User $user, Promotion $promotion): bool
    {
        return $this->update($user, $promotion);
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
