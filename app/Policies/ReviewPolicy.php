<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\User\Permission;
use App\Models\Review;
use App\Models\User;

final class ReviewPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission(Permission::ReviewsModerate);
    }

    public function view(User $user, Review $review): bool
    {
        return $this->viewAny($user) && $user->canAccessBranch($review->branch_id);
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, Review $review): bool
    {
        return false;
    }

    public function moderate(User $user, Review $review): bool
    {
        return $this->view($user, $review);
    }

    public function delete(User $user, Review $review): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
