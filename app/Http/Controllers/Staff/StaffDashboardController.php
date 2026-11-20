<?php

declare(strict_types=1);

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Services\Staff\StaffOperationsService;
use App\Support\StaffBranch;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class StaffDashboardController extends Controller
{
    public function __invoke(Request $request, StaffOperationsService $ops): View
    {
        $branch = StaffBranch::current($request->user());

        return view('staff.dashboard', [
            'branch' => $branch,
            'stats' => $ops->dashboard($request->user(), $branch),
            'tasks' => $ops->todayTasks($request->user(), $branch),
        ]);
    }
}
