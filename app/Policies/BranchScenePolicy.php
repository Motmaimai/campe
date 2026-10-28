<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\User\Permission;

final class BranchScenePolicy extends BranchScopedPolicy
{
    protected function permission(): Permission
    {
        return Permission::ScenesManage;
    }
}
