<?php

declare(strict_types=1);

namespace App\Exceptions\Domain;

final class AccommodationUnavailable extends DomainException
{
    public function status(): int
    {
        return 409;
    }
}
