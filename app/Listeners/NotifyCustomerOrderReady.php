<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Enums\Order\OrderStatus;
use App\Events\OrderStatusChanged;
use App\Notifications\OrderReadyNotification;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;

final class NotifyCustomerOrderReady implements ShouldQueueAfterCommit
{
    public function handle(OrderStatusChanged $event): void
    {
        if ($event->to === OrderStatus::Ready) {
            $event->order->user->notify(new OrderReadyNotification($event->order));
        }
    }
}
