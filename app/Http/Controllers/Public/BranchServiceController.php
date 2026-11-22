<?php

declare(strict_types=1);

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Services\Reservation\BookingPolicyService;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Pages hosting the booking and ordering Livewire components for a branch. */
final class BranchServiceController extends Controller
{
    public function rooms(Branch $branch, BookingPolicyService $policies): View
    {
        abort_unless($branch->status->isPubliclyVisible(), 404);

        return view('public.branches.rooms', [
            'branch' => $branch->load('province'),
            'cover' => $branch->coverUrl() ?? $branch->images()->first()?->url(),
            'rules' => $policies->effective($branch)['rules'],
        ]);
    }

    public function menu(Branch $branch): View
    {
        abort_unless($branch->status->isPubliclyVisible(), 404);

        return view('public.branches.menu', ['branch' => $branch->load('province')]);
    }

    public function stayCheckout(Request $request, Branch $branch): View
    {
        abort_unless($branch->status->isPubliclyVisible(), 404);

        return view('public.checkout.stay', [
            'branch' => $branch->load('province'),
            'params' => $request->only(['type', 'check_in', 'check_out', 'guests', 'quantity']),
        ]);
    }

    public function orderCheckout(Branch $branch): View
    {
        abort_unless($branch->status->isPubliclyVisible(), 404);

        return view('public.checkout.order', ['branch' => $branch->load('province')]);
    }
}
