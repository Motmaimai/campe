<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;

/*
| Run `php artisan schedule:work` (dev) or a cron entry calling `schedule:run`
| every minute (production). Availability never depends on these jobs having
| run; they keep statuses and pending payments tidy.
*/
Schedule::command('reservations:expire-holds')->everyMinute()->withoutOverlapping();
Schedule::command('orders:expire-unpaid')->everyMinute()->withoutOverlapping();
// Reminder emails (deduplicated, so the hourly run never sends twice).
Schedule::command('campe:stay-reminders')->hourly()->between('7:00', '20:00')->withoutOverlapping();

Artisan::command('campe:analytics-purge', function (): void {
    $cutoff = now()->subDays(max(1, (int) config('campe.analytics.retention_days')));
    DB::table('analytics_sessions')->where('last_seen_at', '<', $cutoff)
        ->select('id')->chunkById(500, function ($rows) use ($cutoff): void {
            DB::table('analytics_sessions')->whereIn('id', $rows->pluck('id'))
                ->where('last_seen_at', '<', $cutoff)->delete();
        });
})->purpose('Purge expired first-party analytics sessions and linked records');

Schedule::command('campe:analytics-purge')->daily()->withoutOverlapping();

Artisan::command('campe:attendance-purge-qr', function (): void {
    DB::table('workforce_qr_uses')->where('expires_at', '<=', now())->delete();
    DB::table('workforce_qr')->where('expires_at', '<=', now())->delete();
})->purpose('Xóa dữ liệu xác minh QR chấm công hết hạn');

Schedule::command('campe:attendance-purge-qr')->hourly()->withoutOverlapping();
