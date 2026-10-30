<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Events\ReservationConfirmed;
use App\Notifications\ReservationConfirmedNotification;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;

/** Queued, and only after the confirming transaction commits. */
final class SendReservationConfirmation implements ShouldQueueAfterCommit
{
    public function handle(ReservationConfirmed $event): void
    {
        $event->reservation->user->notify(new ReservationConfirmedNotification($event->reservation));
    }
}
