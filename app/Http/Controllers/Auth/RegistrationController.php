<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Enums\Notification\ActivityEvent;
use App\Events\ActivityOccurred;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\RegisterRequest;
use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/** Public sign-up always creates a Customer; role is never taken from input. */
final class RegistrationController extends Controller
{
    public function create(): View
    {
        return view('auth.register');
    }

    public function store(RegisterRequest $request): RedirectResponse
    {
        $user = User::create($request->safe()->only(['name', 'email', 'phone', 'password']));

        event(new Registered($user));
        ActivityOccurred::dispatch(ActivityEvent::AccountWelcome, $user);
        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->intended(route('account'));
    }
}
