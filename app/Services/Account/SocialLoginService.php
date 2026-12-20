<?php

declare(strict_types=1);

namespace App\Services\Account;

use App\Data\SocialIdentity;
use App\Enums\Notification\ActivityEvent;
use App\Events\ActivityOccurred;
use App\Exceptions\Domain\SocialLoginRefused;
use App\Models\SocialAccount;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Auth\Events\Registered;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Turns an identity vouched for by Google (or a later provider) into a
 * customer account: an existing link signs in, a verified email links to the
 * matching customer, otherwise a new customer is created. Staff and admin
 * accounts never sign in this way (docs/SOCIAL_LOGIN.md).
 */
final class SocialLoginService
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** @throws SocialLoginRefused */
    public function signIn(SocialIdentity $identity): User
    {
        $refusedStaff = null;

        try {
            [$user, $created] = DB::transaction(function () use ($identity, &$refusedStaff): array {
                $link = SocialAccount::query()
                    ->where('provider', $identity->provider)
                    ->where('provider_user_id', $identity->providerUserId)
                    ->lockForUpdate()
                    ->first();

                if ($link !== null) {
                    $user = User::query()->lockForUpdate()->findOrFail($link->user_id);
                    $this->assertCustomer($user, $refusedStaff);
                    $link->forceFill(['email' => $identity->email, 'last_login_at' => now()])->save();

                    return [$user, false];
                }

                if (! $identity->emailVerified || $identity->email === null) {
                    throw SocialLoginRefused::emailNotVerified();
                }

                $user = User::query()
                    ->whereRaw('lower(email) = ?', [$identity->email])
                    ->lockForUpdate()
                    ->first();

                if ($user !== null) {
                    $this->assertCustomer($user, $refusedStaff);
                    $this->link($user, $identity);

                    return [$user, false];
                }

                return [$this->register($identity), true];
            });
        } catch (SocialLoginRefused $refused) {
            if ($refusedStaff instanceof User) {
                // Logged after the rollback so the refusal itself is kept.
                $this->audit->log('auth.social_login_refused', $refusedStaff, [
                    'provider' => $identity->provider->value,
                    'role' => $refusedStaff->role->value,
                ], $refusedStaff);
            }

            throw $refused;
        }

        if ($created) {
            event(new Registered($user));
            ActivityOccurred::dispatch(ActivityEvent::AccountWelcome, $user);
        }

        return $user;
    }

    private function assertCustomer(User $user, ?User &$refusedStaff): void
    {
        if ($user->role->canAccessStaff()) {
            $refusedStaff = $user;

            throw SocialLoginRefused::staffAccount();
        }

        if (! $user->canAccessCustomerArea()) {
            throw SocialLoginRefused::inactive();
        }
    }

    private function link(User $user, SocialIdentity $identity): void
    {
        if ($user->socialAccounts()->where('provider', $identity->provider)->exists()) {
            throw SocialLoginRefused::alreadyLinkedElsewhere();
        }

        // The provider has just vouched for this address.
        if ($user->email_verified_at === null) {
            $user->forceFill(['email_verified_at' => now()])->save();
        }

        $this->createLink($user, $identity);

        $this->audit->log('auth.social_linked', $user, [
            'provider' => $identity->provider->value,
        ], $user);
    }

    private function register(SocialIdentity $identity): User
    {
        $name = $identity->name ?? Str::before((string) $identity->email, '@');

        // Role is the column default (customer); the random password can be replaced via "Quên mật khẩu".
        $user = new User([
            'name' => mb_substr($name, 0, 255),
            'email' => $identity->email,
            'password' => Str::password(40),
        ]);
        $user->forceFill(['email_verified_at' => now()])->save();

        $this->createLink($user, $identity);

        $this->audit->log('auth.social_registered', $user, [
            'provider' => $identity->provider->value,
        ], $user);

        return $user;
    }

    private function createLink(User $user, SocialIdentity $identity): void
    {
        $user->socialAccounts()->create([
            'provider' => $identity->provider,
            'provider_user_id' => $identity->providerUserId,
            'email' => $identity->email,
            'last_login_at' => now(),
        ]);
    }
}
