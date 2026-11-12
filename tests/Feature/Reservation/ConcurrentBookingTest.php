<?php

declare(strict_types=1);

namespace Tests\Feature\Reservation;

use App\Models\Reservation;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\Concerns\BuildsCampeFixtures;
use Tests\TestCase;

/**
 * Real parallel bookings against MySQL/MariaDB (separate PHP processes, separate
 * connections). Guards the row-lock + locking-read design in ReservationService:
 * under REPEATABLE READ a plain snapshot read once let all requests overbook.
 * SQLite serializes every write, so the test is skipped there.
 */
final class ConcurrentBookingTest extends TestCase
{
    use BuildsCampeFixtures;
    use DatabaseTruncation;

    private const WORKERS = 8;

    protected function setUp(): void
    {
        parent::setUp();

        if (! in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            $this->markTestSkipped('Needs MySQL/MariaDB: SQLite serializes all writes, so it cannot race.');
        }
    }

    public function test_parallel_requests_for_the_last_unit_produce_exactly_one_booking(): void
    {
        $type = $this->accommodationType(units: 1);
        $customer = $this->customer();
        $checkIn = CarbonImmutable::now('Asia/Ho_Chi_Minh')->addDays(30)->toDateString();
        $checkOut = CarbonImmutable::now('Asia/Ho_Chi_Minh')->addDays(32)->toDateString();
        $startAt = (int) (microtime(true) * 1000) + 3000;

        $connection = config('database.connections.'.DB::getDefaultConnection());
        $env = [
            'DB_CONNECTION' => DB::getDefaultConnection(),
            'DB_HOST' => (string) $connection['host'],
            'DB_PORT' => (string) $connection['port'],
            'DB_DATABASE' => (string) $connection['database'],
            'DB_USERNAME' => (string) $connection['username'],
            'DB_PASSWORD' => (string) $connection['password'],
        ];

        $processes = [];
        for ($i = 0; $i < self::WORKERS; $i++) {
            $process = new Process([PHP_BINARY, base_path('tests/Support/race-book.php'), (string) $type->id, (string) $customer->id, $checkIn, $checkOut, (string) $startAt], base_path(), $env, null, 60);
            $process->start();
            $processes[] = $process;
        }

        $outcomes = array_map(function (Process $process): string {
            $process->wait();

            return trim($process->getOutput()) ?: 'ERROR: '.$process->getErrorOutput();
        }, $processes);

        $this->assertSame(1, count(array_keys($outcomes, 'BOOKED', true)), 'Outcomes: '.implode(' | ', $outcomes));
        $this->assertSame(self::WORKERS - 1, count(array_keys($outcomes, 'REJECTED', true)), 'Outcomes: '.implode(' | ', $outcomes));
        $this->assertSame(1, Reservation::query()->where('accommodation_type_id', $type->id)->count());
    }
}
