<?php

declare(strict_types=1);

namespace App\Events;

use App\Models\Reservation;
use Illuminate\Foundation\Events\Dispatchable;

final class ReservationConfirmed
{
    use Dispatchable;

    public function __construct(public readonly Reservation $reservation) {}
}
