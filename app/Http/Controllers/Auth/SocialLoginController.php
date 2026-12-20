<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Data\SocialIdentity;
use App\Enums\User\SocialProvider;
use App\Exceptions\Domain\SocialLoginRefused;
use App\Http\Controllers\Controller;
use App\Services\Account\SocialLoginService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\InvalidStateException;
use Symfony\Component\HttpFoundation\RedirectResponse as SymfonyRedirect;
use Throwable;

/**
 * Customer sign-in / sign-up with Google. Socialite stores a random `state`
 * in the session and rejects a callback that does not carry it (CSRF);
 * account rules live in SocialLoginService.
 */
final class SocialLoginController extends Controller
{
    public function redirect(): RedirectResponse|SymfonyRedirect
    {
        if (! SocialProvider::Google->isConfigured()) {
            return $this->fail('Đăng nhập bằng Google hiện chưa được bật. Vui lòng dùng email và mật khẩu.');
        }

        return Socialite::driver(SocialProvider::Google->value)->redirect();
    }

    public function callback(Request $request, SocialLoginService $service): RedirectResponse
    {
        if (! SocialProvider::Google->isConfigured()) {
            return $this->fail('Đăng nhập bằng Google hiện chưa được bật. Vui lòng dùng email và mật khẩu.');
        }

        if ($request->filled('error')) {
            return $this->fail($request->query('error') === 'access_denied'
                ? 'Bạn đã hủy đăng nhập bằng Google.'
                : 'Google không hoàn tất đăng nhập. Vui lòng thử lại.');
        }

        try {
            $googleUser = Socialite::driver(SocialProvider::Google->value)->user();
        } catch (InvalidStateException) {
            return $this->fail('Phiên đăng nhập Google đã hết hạn hoặc không hợp lệ. Vui lòng thử lại.');
        } catch (Throwable $e) {
            report($e);

            return $this->fail('Không thể kết nối với Google lúc này. Vui lòng thử lại sau.');
        }

        try {
            $user = $service->signIn(SocialIdentity::fromGoogle($googleUser));
        } catch (SocialLoginRefused $refused) {
            return $this->fail($refused->getMessage());
        }

        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->intended(route('account'));
    }

    private function fail(string $message): RedirectResponse
    {
        return redirect()->route('login')->withErrors(['domain' => $message]);
    }
}
