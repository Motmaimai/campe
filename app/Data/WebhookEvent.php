<?php

declare(strict_types=1);

namespace App\Data;

/** A verified, normalized provider notification. */
final readonly class WebhookEvent
{
    public const SUCCEEDED = 'payment.succeeded';

    public const FAILED = 'payment.failed';

    /** @param array<string, mixed> $payload */
    public function __construct(
        public string $eventId,
        public string $type,
        public string $paymentReference,
        public ?string $providerReference,
        public ?string $amount,
        public ?string $failureReason,
        public array $payload,
    ) {}
}
