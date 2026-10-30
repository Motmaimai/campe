<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Reservation\ReservationService;
use Illuminate\Console\Command;
use Symfony\Component\Console\Attribute\AsCommand;

/** Availability already ignores stale holds; this makes their status (and payments) reflect it. */
#[AsCommand(name: 'reservations:expire-holds', description: 'Expire unpaid reservation holds whose time has passed')]
final class ExpireReservationHolds extends Command
{
    public function handle(ReservationService $reservations): int
    {
        $count = $reservations->expireStaleHolds();
        $this->info("Expired {$count} reservation hold(s).");

        return self::SUCCESS;
    }
}
