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
        /** The customer's own stay at this branch the order belongs to (required to charge it to the stay). */
        public ?int $reservationId = null,
        public ?string $qrToken = null,
    ) {}
}
