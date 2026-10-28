<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\User\Permission;
use App\Models\SceneHotspot;
use Illuminate\Database\Eloquent\Model;

final class SceneHotspotPolicy extends BranchScopedPolicy
{
    protected function permission(): Permission
    {
        return Permission::ScenesManage;
    }

    protected function branchIdOf(Model $record): ?int
    {
        /** @var SceneHotspot $record */
        return $record->scene?->branch_id;
    }
}
