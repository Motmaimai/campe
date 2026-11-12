<?php

declare(strict_types=1);

namespace App\Services\Stay;

use App\Enums\Reservation\ReservationStatus;
use App\Models\Reservation;
use App\Models\User;

/** Finds the guest's "current" trip: the stay they are in, else one arriving within a day. Memoized per request. */
final class StayLocator
{
    /** @var array<int, Reservation|null> */
    private array $memo = [];

    public function currentFor(User $user): ?Reservation
    {
        if (array_key_exists($user->id, $this->memo)) {
            return $this->memo[$user->id];
        }

        $inHouse = Reservation::query()->where('user_id', $user->id)->where('status', ReservationStatus::CheckedIn)
            ->with('branch')->orderByDesc('checked_in_at')->first();

        $arriving = $inHouse ?? Reservation::query()->where('user_id', $user->id)->where('status', ReservationStatus::Confirmed)
            ->whereBetween('check_in', [now()->subDay()->toDateString(), now()->addDay()->toDateString()])
            ->with('branch')->orderBy('check_in')->first();

        return $this->memo[$user->id] = $arriving;
    }

    /** The guest's in-house stay at a branch, which drink orders can be charged to. */
    public function inHouseAt(User $user, int $branchId): ?Reservation
    {
        return Reservation::query()->where('user_id', $user->id)->where('branch_id', $branchId)
            ->where('status', ReservationStatus::CheckedIn)->with('units')->latest('checked_in_at')->first();
    }
}
