<?php

declare(strict_types=1);

namespace App\Events;

use App\Enums\Notification\ActivityEvent;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Something customers or staff may need to hear about happened. Dispatched
 * only after the surrounding transaction commits; listeners queue the actual
 * email / Telegram delivery.
 *
 * @param  array<string, mixed>  $context  extra facts (e.g. payment amount, previous status)
 */
final class ActivityOccurred implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public readonly ActivityEvent $event,
        public readonly Model $subject,
        public readonly array $context = [],
    ) {}

    /** Stable key identifying this occurrence, used to never deliver it twice. */
    public function dedupeKey(): string
    {
        $suffix = $this->context['dedupe'] ?? '';

        return $this->event->value.':'.$this->subject->getMorphClass().':'.$this->subject->getKey().($suffix !== '' ? ':'.$suffix : '');
    }
}
