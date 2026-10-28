<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\User\Permission;
use App\Models\Payment;
use App\Models\User;

final class PaymentPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission(Permission::PaymentsView);
    }

    public function view(User $user, Payment $payment): bool
    {
        return $user->hasPermission(Permission::PaymentsView) && $user->canAccessBranch($payment->branch_id);
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, Payment $payment): bool
    {
        return false;
    }

    public function delete(User $user, Payment $payment): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }

    public function recordOffline(User $user, Payment $payment): bool
    {
        return $user->hasPermission(Permission::PaymentsRecordOffline) && $user->canAccessBranch($payment->branch_id);
    }

    public function refund(User $user, Payment $payment): bool
    {
        return $user->hasPermission(Permission::RefundsCreate) && $user->canAccessBranch($payment->branch_id);
    }
}
