<?php

declare(strict_types=1);

namespace App\Data;

use App\Exceptions\Domain\InvalidStayDates;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;
use DateTimeInterface;

/**
 * A stay as the half-open interval [checkIn, checkOut). The check-out date is
 * not an occupied night. Construct via ::fromDates() to get validation.
 */
final readonly class StayPeriod
{
    private function __construct(
        public CarbonImmutable $checkIn,
        public CarbonImmutable $checkOut,
    ) {}

    /**
     * @param  CarbonImmutable  $today  "Today" in the branch timezone.
     *
     * @throws InvalidStayDates
     */
    public static function fromDates(
        string|DateTimeInterface $checkIn,
        string|DateTimeInterface $checkOut,
        CarbonImmutable $today,
    ): self {
        try {
            $in = CarbonImmutable::parse($checkIn instanceof DateTimeInterface ? $checkIn->format('Y-m-d') : $checkIn)->startOfDay();
            $out = CarbonImmutable::parse($checkOut instanceof DateTimeInterface ? $checkOut->format('Y-m-d') : $checkOut)->startOfDay();
        } catch (\Throwable) {
            throw new InvalidStayDates('Please choose valid dates.');
        }

        $today = CarbonImmutable::parse($today->format('Y-m-d'))->startOfDay();

        if ($out->lte($in)) {
            throw new InvalidStayDates('Check-out must be at least one night after check-in.');
        }

        if ($in->lt($today)) {
            throw new InvalidStayDates('Check-in cannot be in the past.');
        }

        $maxNights = (int) config('campe.reservations.max_nights');
        if ($in->diffInDays($out) > $maxNights) {
            throw new InvalidStayDates("Stays are limited to {$maxNights} nights per booking.");
        }

        $maxAdvance = (int) config('campe.reservations.max_advance_days');
        if ($today->diffInDays($in) > $maxAdvance) {
            throw new InvalidStayDates("Bookings open {$maxAdvance} days in advance.");
        }

        return new self($in, $out);
    }

    /** For already-persisted reservations; skips "not in the past" validation. */
    public static function fromStored(DateTimeInterface $checkIn, DateTimeInterface $checkOut): self
    {
        return new self(
            CarbonImmutable::parse($checkIn->format('Y-m-d')),
            CarbonImmutable::parse($checkOut->format('Y-m-d')),
        );
    }

    public function nights(): int
    {
        return (int) $this->checkIn->diffInDays($this->checkOut);
    }

    public function lastNight(): CarbonImmutable
    {
        return $this->checkOut->subDay();
    }

    /** @return list<CarbonImmutable> Each occupied night (check-in through the night before check-out). */
    public function eachNight(): array
    {
        $nights = [];
        foreach (CarbonPeriod::create($this->checkIn, $this->lastNight()) as $night) {
            $nights[] = CarbonImmutable::parse($night->format('Y-m-d'));
        }

        return $nights;
    }
}
