<?php

declare(strict_types=1);

namespace App\Data;

use App\Enums\User\SocialProvider;
use Laravel\Socialite\Contracts\User as SocialiteUser;
use Laravel\Socialite\Two\User as OAuthTwoUser;

/** The facts an identity provider vouched for, independent of Socialite. */
final readonly class SocialIdentity
{
    public function __construct(
        public SocialProvider $provider,
        public string $providerUserId,
        public ?string $email,
        public bool $emailVerified,
        public ?string $name,
    ) {}

    /** Google's userinfo carries `email_verified`; anything but an explicit true counts as unverified. */
    public static function fromGoogle(SocialiteUser $user): self
    {
        $raw = $user instanceof OAuthTwoUser ? $user->getRaw() : [];
        $verified = $raw['email_verified'] ?? $raw['verified_email'] ?? false;
        $email = $user->getEmail();

        return new self(
            provider: SocialProvider::Google,
            providerUserId: (string) $user->getId(),
            email: filled($email) ? mb_strtolower(trim($email)) : null,
            emailVerified: $verified === true || $verified === 'true',
            name: filled($user->getName()) ? trim((string) $user->getName()) : null,
        );
    }
}
