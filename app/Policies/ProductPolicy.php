<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\User\Permission;
use App\Models\Product;
use App\Models\User;
use App\Services\Menu\MenuService;

final class ProductPolicy
{
    public function __construct(private readonly MenuService $menu) {}

    public function viewAny(User $user): bool
    {
        return $user->hasPermission(Permission::CatalogManage) || $user->hasPermission(Permission::MenuManage);
    }

    public function view(User $user, Product $product): bool
    {
        return $this->viewAny($user) && ($product->isShared() || $user->canAccessBranch($product->branch_id));
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user, Product $product): bool
    {
        return $this->menu->canManageProduct($user, $product);
    }

    public function delete(User $user, Product $product): bool
    {
        return $this->menu->canManageProduct($user, $product);
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
