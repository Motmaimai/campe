<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\Notification\ActivityEvent;
use App\Enums\Reservation\ReservationStatus;
use App\Events\ActivityOccurred;
use App\Models\Branch;
use App\Models\Reservation;
use Illuminate\Console\Command;
use Symfony\Component\Console\Attribute\AsCommand;

/**
 * Check-in reminder (day before arrival), check-out reminder (morning of
 * departure) and a thank-you (day after check-out), per branch business date.
 * Safe to run repeatedly: each reminder has a dedupe key.
 */
#[AsCommand(name: 'campe:stay-reminders', description: 'Send check-in / check-out reminders and post-stay thank-you emails')]
final class SendStayReminders extends Command
{
    public function handle(): int
    {
        $sent = 0;

        foreach (Branch::query()->get() as $branch) {
            $today = $branch->today();

            $batches = [
                [ActivityEvent::CheckInReminder, ReservationStatus::Confirmed, 'check_in', $today->addDay()],
                [ActivityEvent::CheckOutReminder, ReservationStatus::CheckedIn, 'check_out', $today],
                [ActivityEvent::StayThankYou, ReservationStatus::CheckedOut, 'check_out', $today->subDay()],
            ];

            foreach ($batches as [$event, $status, $column, $date]) {
                Reservation::query()
                    ->where('branch_id', $branch->id)
                    ->where('status', $status)
                    ->whereDate($column, $date->toDateString())
                    ->each(function (Reservation $reservation) use ($event, &$sent): void {
                        ActivityOccurred::dispatch($event, $reservation);
                        $sent++;
                    });
            }
        }

        $this->info("{$sent} reminder(s) processed.");

        return self::SUCCESS;
    }
}
