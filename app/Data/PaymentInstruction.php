<?php

declare(strict_types=1);

namespace App\Data;

/** What the customer must do next for a payment. */
final readonly class PaymentInstruction
{
    /** @param array<string, string> $details label => value */
    public function __construct(
        public string $summary,
        public ?string $redirectUrl = null,
        public array $details = [],
    ) {}

    public function requiresRedirect(): bool
    {
        return $this->redirectUrl !== null;
    }
}
