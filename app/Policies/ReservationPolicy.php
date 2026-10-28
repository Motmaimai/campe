<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\User\Permission;
use App\Models\Reservation;
use App\Models\User;

final class ReservationPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission(Permission::ReservationsView);
    }

    public function view(User $user, Reservation $reservation): bool
    {
        return $reservation->user_id === $user->id
            || ($user->hasPermission(Permission::ReservationsView) && $user->canAccessBranch($reservation->branch_id));
    }

    /** Reservations are created through the booking flow only. */
    public function create(User $user): bool
    {
        return false;
    }

    /** No free-form edits: every change is a ReservationService transition. */
    public function update(User $user, Reservation $reservation): bool
    {
        return false;
    }

    public function delete(User $user, Reservation $reservation): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }

    public function cancel(User $user, Reservation $reservation): bool
    {
        return $reservation->user_id === $user->id || $this->manage($user, $reservation);
    }

    public function manage(User $user, Reservation $reservation): bool
    {
        return $user->hasPermission(Permission::ReservationsManage) && $user->canAccessBranch($reservation->branch_id);
    }

    public function checkIn(User $user, Reservation $reservation): bool
    {
        return $user->hasPermission(Permission::ReservationsCheckIn) && $user->canAccessBranch($reservation->branch_id);
    }

    /** Staff see only what fulfilment needs; email/special data is for managers. */
    public function viewContactDetails(User $user, Reservation $reservation): bool
    {
        return $reservation->user_id === $user->id || $this->manage($user, $reservation);
    }
}
