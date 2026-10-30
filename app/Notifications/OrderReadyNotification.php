<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\Order;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class OrderReadyNotification extends Notification
{
    use Queueable;

    public function __construct(public readonly Order $order) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $o = $this->order->loadMissing('branch');

        return (new MailMessage)
            ->subject("Order {$o->code} is ready")
            ->line($o->type->requiresLocation() && $o->delivery_location
                ? "Your order is on its way to {$o->delivery_location}."
                : "Your order is ready at the {$o->branch->name} coffee bar.")
            ->action('Track order', route('orders.show', $o));
    }
}
