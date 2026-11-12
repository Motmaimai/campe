<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Events\ActivityOccurred;
use App\Services\Notification\TelegramService;

final class QueueTelegramNotifications
{
    public function __construct(private readonly TelegramService $telegram) {}

    public function handle(ActivityOccurred $event): void
    {
        $this->telegram->queueFor($event);
    }
}
