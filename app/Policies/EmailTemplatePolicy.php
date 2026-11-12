<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\User\Permission;
use App\Models\EmailTemplate;
use App\Models\User;

/** Email content is platform configuration: Super Admin only. Templates are disabled, never deleted. */
final class EmailTemplatePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission(Permission::SettingsManage);
    }

    public function view(User $user, EmailTemplate $template): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user, EmailTemplate $template): bool
    {
        return $this->viewAny($user);
    }

    public function delete(User $user, EmailTemplate $template): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
