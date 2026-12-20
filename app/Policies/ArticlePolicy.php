<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\User\Permission;
use App\Models\Article;
use App\Models\User;

/** News articles are platform content: articles.manage (Super Admin). */
final class ArticlePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission(Permission::ArticlesManage);
    }

    public function view(User $user, Article $article): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user, Article $article): bool
    {
        return $this->viewAny($user);
    }

    public function delete(User $user, Article $article): bool
    {
        return $this->viewAny($user);
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
