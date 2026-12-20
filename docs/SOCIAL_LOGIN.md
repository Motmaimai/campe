# Customer sign-in with Google (2026-12-20)

Customers can sign in or create an account with **"Tiếp tục với Google"** on
`/login` and `/register`. Staff and admins keep email + password only.

## Flow

| Step | Where |
|---|---|
| Button → `GET /auth/google/redirect` (`auth.google.redirect`, `guest`, `throttle:20,1`) | `SocialLoginController::redirect` → Socialite `google` driver. Socialite stores a random `state` in the session. |
| Google → `GET /auth/google/callback` (`auth.google.callback`) | `SocialLoginController::callback`: cancelled consent (`?error=access_denied`), other provider errors, a missing/forged `state` (`InvalidStateException`) and network failures each return to `/login` with a Vietnamese `domain` error. |
| Account decision | `App\Services\Account\SocialLoginService::signIn(SocialIdentity)` — the only code that creates or links social accounts. |
| Session | `Auth::login()` (no "remember me") + session regeneration; redirect to the intended page or `/account`. |

## Account rules (`SocialLoginService`)

1. **Existing link** (`social_accounts.provider + provider_user_id` = Google `sub`) → sign in that user. A change of the Google address does not matter.
2. **Otherwise Google must say the email is verified** (`email_verified === true`); anything else is refused — no linking and no new account.
3. **Verified email matches a user** (case-insensitive) → link Google to that account, mark the email verified if it was not, audit `auth.social_linked`. Refused if that account already has a different Google link.
4. **No match** → new **customer** (role from the column default, never from input), `email_verified_at = now()`, random password (the customer can set one via "Quên mật khẩu"), audit `auth.social_registered`, `Registered` event and `ActivityEvent::AccountWelcome` (same as the email sign-up).
5. **Staff and admins are always refused** (`UserRole::canAccessStaff()` — Super Admin, Branch Admin, Branch Staff), whether found by link or by email, and nothing is linked. The refusal is audited as `auth.social_login_refused`. So Google can never open `/admin` or `/staff`. A customer later promoted to staff loses Google sign-in.
6. Inactive accounts are refused.

All writes run in one transaction with row locks; `UNIQUE(provider, provider_user_id)` and `UNIQUE(user_id, provider)` back it up.

## Data

`social_accounts`: `user_id → users CASCADE`, `provider` (`App\Enums\User\SocialProvider`), `provider_user_id`, `email` (last seen, informational), `last_login_at`. No OAuth tokens are stored.

## Configuration

`.env` (never committed; `.env.example` has empty placeholders):

```
GOOGLE_CLIENT_ID=
GOOGLE_CLIENT_SECRET=
GOOGLE_REDIRECT_URI="${APP_URL}/auth/google/callback"
```

Read through `config/services.php` → `services.google`. When the id or secret is empty the button still shows, and the redirect returns to `/login` with "Đăng nhập bằng Google hiện chưa được bật".

### Google Cloud Console

1. APIs & Services → **OAuth consent screen**: user type *External*, app name "Campe", support email, scopes `openid`, `email`, `profile`; add test users while in *Testing*, then publish.
2. APIs & Services → **Credentials → Create credentials → OAuth client ID**, type **Web application**.
3. **Authorized redirect URIs**: `https://<production-domain>/auth/google/callback`, plus `http://campe.test/auth/google/callback` (or the `https://` form if Herd serves TLS) for local work. It must match `GOOGLE_REDIRECT_URI` exactly.
4. Copy the client id and secret into `.env`, then `php artisan config:clear`.

## Tests

`tests/Feature/Authorization/GoogleLoginTest.php` swaps the Socialite factory for a fake: new account, link by verified email (and later sign-in by link), unverified email refused, staff/branch admin/super admin refused and audited, promoted customer refused, inactive refused, cancelled consent, forged `state` (both the fake and the real driver), unconfigured provider.
