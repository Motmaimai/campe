<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\Reservation;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class ReservationConfirmedNotification extends Notification
{
    use Queueable;

    public function __construct(public readonly Reservation $reservation) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $r = $this->reservation->loadMissing(['branch', 'accommodationType']);

        return (new MailMessage)
            ->subject("Your stay at {$r->branch->name} is confirmed ({$r->code})")
            ->greeting('See you soon!')
            ->line("{$r->accommodationType->name} × {$r->quantity} for {$r->guests} guest(s).")
            ->line('Check-in: '.$r->check_in->format('l d M Y').' from '.substr((string) $r->branch->check_in_time, 0, 5))
            ->line('Check-out: '.$r->check_out->format('l d M Y').' by '.substr((string) $r->branch->check_out_time, 0, 5))
            ->line('Total: '.format_money($r->total, $r->currency))
            ->action('View reservation', route('reservations.show', $r));
    }
}
