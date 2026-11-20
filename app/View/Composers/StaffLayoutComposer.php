<?php

declare(strict_types=1);

namespace App\View\Composers;

use App\Enums\Reservation\ReservationStatus;
use App\Models\Reservation;
use App\Support\BranchScope;
use App\Support\StaffBranch;
use App\Support\StaffNavigation;
use Illuminate\View\View;

/** Data for the staff layouts (no queries in Blade). */
final class StaffLayoutComposer
{
    public function compose(View $view): void
    {
        $user = auth()->user();
        if ($user === null) {
            return;
        }

        $branch = StaffBranch::current($user);

        $view->with([
            'staffUser' => $user,
            'staffBranch' => $branch,
            'staffBranches' => BranchScope::isSingleBranch($user) ? [] : BranchScope::options($user),
            'staffNav' => StaffNavigation::items($user),
            // Notifications: online check-in requests waiting for the desk.
            'staffAlerts' => Reservation::query()->where('branch_id', $branch->id)
                ->where('status', ReservationStatus::Confirmed)->whereNotNull('checkin_requested_at')->count(),
        ]);
    }
}
