<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Events\ActivityOccurred;
use App\Services\Notification\EmailService;

/** Records and queues the customer email for an activity (sending happens in SendTemplatedEmail). */
final class QueueActivityEmail
{
    public function __construct(private readonly EmailService $emails) {}

    public function handle(ActivityOccurred $event): void
    {
        $this->emails->queueFor($event);
    }
}
