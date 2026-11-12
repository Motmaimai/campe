<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Enums\Email\EmailStatus;
use App\Models\EmailLog;
use App\Services\Notification\EmailService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/** Delivers one email_logs row. Retries with back-off; a final failure is recorded on the log. */
final class SendTemplatedEmail implements ShouldQueue
{
    use Queueable;

    public int $tries = 4;

    /** @var list<int> seconds */
    public array $backoff = [60, 300, 1800];

    public function __construct(public readonly int $logId) {}

    public function handle(EmailService $emails): void
    {
        $log = EmailLog::query()->find($this->logId);

        if ($log === null || $log->status !== EmailStatus::Queued) {
            return; // deleted, already sent, or cancelled
        }

        $emails->deliver($log);
    }

    public function failed(?Throwable $e): void
    {
        $log = EmailLog::query()->find($this->logId);

        if ($log !== null) {
            app(EmailService::class)->markFailed($log, $e?->getMessage() ?? 'Không rõ lỗi');
        }
    }
}
