<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\User\Permission;
use App\Models\ArticleCategory;
use App\Models\User;

/** Article categories: articles.manage (Super Admin). */
final class ArticleCategoryPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission(Permission::ArticlesManage);
    }

    public function view(User $user, ArticleCategory $category): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user, ArticleCategory $category): bool
    {
        return $this->viewAny($user);
    }

    public function delete(User $user, ArticleCategory $category): bool
    {
        return $this->viewAny($user);
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
