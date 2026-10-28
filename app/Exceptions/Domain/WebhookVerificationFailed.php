<?php

declare(strict_types=1);

namespace App\Exceptions\Domain;

final class WebhookVerificationFailed extends DomainException
{
    public function status(): int
    {
        return 400;
    }
}
