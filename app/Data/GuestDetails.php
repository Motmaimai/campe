<?php

declare(strict_types=1);

namespace App\Data;

final readonly class GuestDetails
{
    public function __construct(
        public string $name,
        public string $email,
        public string $phone,
        public ?string $specialRequests = null,
    ) {}
}
