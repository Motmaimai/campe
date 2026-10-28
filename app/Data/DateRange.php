<?php

declare(strict_types=1);

namespace App\Data;

use Carbon\CarbonImmutable;

/** A reporting window: whole local days [from, to] in the display timezone. */
final readonly class DateRange
{
    public function __construct(
        public CarbonImmutable $from,
        public CarbonImmutable $to,
    ) {}

    public static function lastDays(int $days, ?string $timezone = null): self
    {
        $tz = $timezone ?? (string) config('campe.display_timezone');
        $today = CarbonImmutable::now($tz)->startOfDay();

        return new self($today->subDays($days - 1), $today);
    }

    public static function between(string $from, string $to, ?string $timezone = null): self
    {
        $tz = $timezone ?? (string) config('campe.display_timezone');

        return new self(CarbonImmutable::parse($from, $tz)->startOfDay(), CarbonImmutable::parse($to, $tz)->startOfDay());
    }

    /** @return array{CarbonImmutable, CarbonImmutable} UTC instants [start, end) for timestamp columns */
    public function utcBounds(): array
    {
        return [$this->from->utc(), $this->to->addDay()->utc()];
    }

    /** @return list<string> Y-m-d for each local day */
    public function days(): array
    {
        $days = [];
        for ($d = $this->from; $d->lte($this->to); $d = $d->addDay()) {
            $days[] = $d->format('Y-m-d');
        }

        return $days;
    }

    public function label(): string
    {
        return $this->from->format('d M Y').' – '.$this->to->format('d M Y');
    }
}
