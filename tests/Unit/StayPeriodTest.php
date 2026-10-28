<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Data\StayPeriod;
use App\Exceptions\Domain\InvalidStayDates;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class StayPeriodTest extends TestCase
{
    private CarbonImmutable $today;

    protected function setUp(): void
    {
        parent::setUp();
        $this->today = CarbonImmutable::parse('2026-11-10');
    }

    public function test_it_counts_nights_on_a_half_open_interval(): void
    {
        $period = StayPeriod::fromDates('2026-11-12', '2026-11-15', $this->today);

        $this->assertSame(3, $period->nights());
        $this->assertSame(['2026-11-12', '2026-11-13', '2026-11-14'], array_map(fn ($d) => $d->toDateString(), $period->eachNight()));
        $this->assertSame('2026-11-14', $period->lastNight()->toDateString());
    }

    public function test_check_in_today_is_allowed(): void
    {
        $this->assertSame(1, StayPeriod::fromDates('2026-11-10', '2026-11-11', $this->today)->nights());
    }

    /** @return array<string, array{string, string}> */
    public static function invalidRanges(): array
    {
        return [
            'same day' => ['2026-11-12', '2026-11-12'],
            'check-out before check-in' => ['2026-11-12', '2026-11-11'],
            'check-in in the past' => ['2026-11-09', '2026-11-11'],
            'too many nights' => ['2026-11-12', '2026-12-12'],
            'too far ahead' => ['2028-01-01', '2028-01-02'],
            'garbage' => ['not-a-date', '2026-11-12'],
        ];
    }

    #[DataProvider('invalidRanges')]
    public function test_it_rejects_invalid_ranges(string $in, string $out): void
    {
        $this->expectException(InvalidStayDates::class);

        StayPeriod::fromDates($in, $out, $this->today);
    }
}
