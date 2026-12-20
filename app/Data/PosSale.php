<?php

declare(strict_types=1);

namespace App\Data;

use App\Enums\Order\OrderType;
use App\Enums\Payment\PaymentMethod;
use App\Support\Money;

/**
 * What the counter submits for one POS sale. Prices are NOT part of it:
 * $expectedSubtotal (whole đồng) is only what the screen showed, used to detect a
 * price change between display and checkout — the server always reprices.
 */
final readonly class PosSale
{
    public function __construct(
        public OrderType $type,
        public PaymentMethod $method,
        public string $idempotencyKey,
        public int $expectedSubtotal,
        public ?string $location = null,
        public ?string $customerName = null,
        public ?string $customerPhone = null,
        public ?string $notes = null,
        public ?Money $discount = null,
        public ?string $discountReason = null,
        public ?Money $tendered = null,
        public ?int $reservationId = null,
        public ?string $promotionCode = null,
        /** Promotion discount the screen showed (whole đồng); a different server figure refuses the sale. */
        public ?int $expectedPromotionDiscount = null,
    ) {}
}
