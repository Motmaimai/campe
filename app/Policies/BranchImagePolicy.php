<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\User\Permission;

final class BranchImagePolicy extends BranchScopedPolicy
{
    protected function permission(): Permission
    {
        return Permission::BranchesUpdate;
    }
}
