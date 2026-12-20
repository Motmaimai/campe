<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Events\ActivityOccurred;
use App\Models\Reservation;
use App\Services\Performance\ReferralService;

/** Keeps a booking's referral commission in step with the booking (rejected when it is cancelled, expires or no-shows). */
final class SyncReferralCommission
{
    public function __construct(private readonly ReferralService $referrals) {}

    public function handle(ActivityOccurred $event): void
    {
        if ($event->subject instanceof Reservation) {
            $this->referrals->sync($event->subject);
        }
    }
}
