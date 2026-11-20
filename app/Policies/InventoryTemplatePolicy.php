<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\User\Permission;

final class InventoryTemplatePolicy extends BranchScopedPolicy
{
    protected function permission(): Permission
    {
        return Permission::InventoryManage;
    }
}
