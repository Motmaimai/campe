<?php

declare(strict_types=1);

namespace App\Data;

use App\Enums\Order\OrderType;

final readonly class CheckoutDetails
{
    public function __construct(
        public string $name,
        public string $phone,
        public ?string $email,
        public OrderType $type,
        public ?string $location = null,
        public ?string $notes = null,
    ) {}
}
