<?php

declare(strict_types=1);

namespace App\Exceptions\Domain;

use RuntimeException;

/**
 * Base class for business-rule violations. Messages are written for end users
 * and are safe to display; they must never contain internal details.
 */
abstract class DomainException extends RuntimeException
{
    /** HTTP status used when the exception escapes to the HTTP layer. */
    public function status(): int
    {
        return 422;
    }
}
