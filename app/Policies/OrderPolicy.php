<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\User\Permission;
use App\Models\Order;
use App\Models\User;

final class OrderPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission(Permission::OrdersView);
    }

    public function view(User $user, Order $order): bool
    {
        return $order->user_id === $user->id
            || ($user->hasPermission(Permission::OrdersView) && $user->canAccessBranch($order->branch_id));
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, Order $order): bool
    {
        return false;
    }

    public function delete(User $user, Order $order): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }

    public function process(User $user, Order $order): bool
    {
        return $user->hasPermission(Permission::OrdersProcess) && $user->canAccessBranch($order->branch_id);
    }

    public function cancel(User $user, Order $order): bool
    {
        return $order->user_id === $user->id || $this->process($user, $order);
    }
}
