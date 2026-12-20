<?php

declare(strict_types=1);

namespace Tests\Feature\Promotion;

use App\Enums\Promotion\RedemptionStatus;
use App\Models\Branch;
use App\Models\Promotion;
use App\Models\PromotionRedemption;
use App\Models\Reservation;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\Concerns\BuildsCampeFixtures;
use Tests\Concerns\BuildsPromotions;
use Tests\TestCase;

/**
 * Real parallel checkouts racing for the last uses of a code (separate PHP
 * processes and connections, MySQL/MariaDB). Guards the promotion row lock
 * (SELECT … FOR UPDATE) + locking per-customer count in PromotionService.
 * SQLite serializes every write, so this test is skipped there; the
 * deterministic version runs in PromotionUsageLimitTest.
 */
final class ConcurrentPromotionTest extends TestCase
{
    use BuildsCampeFixtures;
    use BuildsPromotions;
    use DatabaseTruncation;

    private const WORKERS = 8;

    private const LIMIT = 3;

    protected function setUp(): void
    {
        // Decide before booting: truncating an in-memory SQLite database first would only waste a migration.
        if (! in_array(getenv('DB_CONNECTION') ?: ($_ENV['DB_CONNECTION'] ?? ''), ['mysql', 'mariadb'], true)) {
            $this->markTestSkipped('Needs MySQL/MariaDB: SQLite serializes all writes, so it cannot race.');
        }

        parent::setUp();
    }

    public function test_parallel_checkouts_never_exceed_the_usage_limit(): void
    {
        // The global booking policy row comes from its migration; an earlier truncating test may have removed it.
        DB::table('booking_policies')->insertOrIgnore(['id' => 1, 'rules' => '{}', 'locked_rules' => '[]']);
        $branch = Branch::factory()->create();
        $promotion = $this->promotion(['code' => 'RACE', 'usage_limit' => self::LIMIT]);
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
            // A separate accommodation type and customer per worker: only the promotion lock serializes them.
            $type = $this->accommodationType($branch, units: 1);
            $customer = User::factory()->create();
            $process = new Process([PHP_BINARY, base_path('tests/Support/race-promo.php'), (string) $type->id, (string) $customer->id, 'RACE', $checkIn, $checkOut, (string) $startAt], base_path(), $env, null, 60);
            $process->start();
            $processes[] = $process;
        }

        $outcomes = array_map(function (Process $process): string {
            $process->wait();

            return trim($process->getOutput()) ?: 'ERROR: '.$process->getErrorOutput();
        }, $processes);

        $summary = 'Outcomes: '.implode(' | ', $outcomes);
        $this->assertSame(self::LIMIT, count(array_keys($outcomes, 'REDEEMED', true)), $summary);
        $this->assertSame(self::WORKERS - self::LIMIT, count(array_keys($outcomes, 'REFUSED', true)), $summary);
        $this->assertSame(self::LIMIT, Promotion::query()->findOrFail($promotion->id)->used_count);
        $this->assertSame(self::LIMIT, PromotionRedemption::query()->where('status', RedemptionStatus::Applied)->count());
        $this->assertSame(self::LIMIT, Reservation::query()->count());
    }
}
