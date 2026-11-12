<?php

declare(strict_types=1);

namespace App\Data;

/** What the customer must do next for a payment. */
final readonly class PaymentInstruction
{
    /**
     * @param  array<string, string>  $details  label => value (labels are English; views translate them)
     * @param  string|null  $qrPayload  a scannable payment payload (e.g. VietQR) the view renders as a QR code
     * @param  bool  $confirmsAutomatically  whether the provider notifies us, so the page can wait for confirmation
     */
    public function __construct(
        public string $summary,
        public ?string $redirectUrl = null,
        public array $details = [],
        public ?string $qrPayload = null,
        public bool $confirmsAutomatically = false,
    ) {}

    public function requiresRedirect(): bool
    {
        return $this->redirectUrl !== null;
    }

    public function hasQrCode(): bool
    {
        return $this->qrPayload !== null;
    }
}
