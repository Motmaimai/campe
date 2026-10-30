<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Schedule;

/*
| Run `php artisan schedule:work` (dev) or a cron entry calling `schedule:run`
| every minute (production). Availability never depends on these jobs having
| run; they keep statuses and pending payments tidy.
*/
Schedule::command('reservations:expire-holds')->everyMinute()->withoutOverlapping();
Schedule::command('orders:expire-unpaid')->everyMinute()->withoutOverlapping();
