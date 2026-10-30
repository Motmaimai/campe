<?php

declare(strict_types=1);

namespace App\Http\Controllers\Account;

use App\Enums\Reservation\ReservationStatus;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class AccountController extends Controller
{
    public function __invoke(Request $request): View
    {
        $user = $request->user();

        return view('account.index', [
            'user' => $user,
            'upcoming' => $user->reservations()
                ->whereIn('status', [ReservationStatus::PendingPayment, ReservationStatus::Confirmed, ReservationStatus::CheckedIn])
                ->where('check_out', '>=', now()->toDateString())
                ->with(['branch:id,name,slug', 'accommodationType:id,name'])
                ->orderBy('check_in')->limit(5)->get(),
            'orders' => $user->orders()->with('branch:id,name,slug')->latest()->limit(5)->get(),
        ]);
    }
}
