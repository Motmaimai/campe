<?php

declare(strict_types=1);

namespace App\Data;

/** What a guest confirms when checking in online. */
final readonly class CheckInDetails
{
    public function __construct(
        public string $guestName,
        public string $guestPhone,
        public int $guests,
        public ?string $arrivalTime = null,
        public ?string $note = null,
    ) {}

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'guest_name' => $this->guestName,
            'guest_phone' => $this->guestPhone,
            'guests' => $this->guests,
            'arrival_time' => $this->arrivalTime,
            'note' => $this->note,
        ];
    }
}
