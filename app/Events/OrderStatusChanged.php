<?php

declare(strict_types=1);

namespace App\Events;

use App\Enums\Order\OrderStatus;
use App\Models\Order;
use Illuminate\Foundation\Events\Dispatchable;

final class OrderStatusChanged
{
    use Dispatchable;

    public function __construct(
        public readonly Order $order,
        public readonly OrderStatus $from,
        public readonly OrderStatus $to,
    ) {}
}
