<?php

declare(strict_types=1);

namespace App\Enums\User;

/** External identity providers a customer may sign in with. */
enum SocialProvider: string
{
    case Google = 'google';

    public function label(): string
    {
        return match ($this) {
            self::Google => 'Google',
        };
    }

    /** Configured with a client id and secret in config/services.php. */
    public function isConfigured(): bool
    {
        return filled(config("services.{$this->value}.client_id"))
            && filled(config("services.{$this->value}.client_secret"));
    }
}
