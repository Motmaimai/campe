<?php

declare(strict_types=1);

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Services\Performance\ReferralService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * A staff member's referral link (/gioi-thieu/{code}). Remembers the code in
 * the visitor's session (no extra cookie) so the booking made in this visit
 * is credited, then shows the branch's stays. Unknown or retired codes just
 * go to the home page.
 */
final class ReferralController extends Controller
{
    public function __invoke(Request $request, string $code, ReferralService $referrals): RedirectResponse
    {
        $link = $referrals->visit($code);
        if ($link === null) {
            return redirect()->route('home');
        }

        $request->session()->put(ReferralService::SESSION_KEY, $link->code);

        return redirect()->route('branches.rooms', $link->branch()->firstOrFail());
    }
}
