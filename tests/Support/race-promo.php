<?php

declare(strict_types=1);

/*
 * Subprocess for ConcurrentPromotionTest: boots the app against the database given
 * in the environment, waits until a shared start time, then books a stay with a
 * discount code. Each worker books a different accommodation type, so only the
 * promotion row lock serializes them.
 * Usage: php race-promo.php <type-id> <user-id> <code> <check-in> <check-out> <start-at-unix-ms>
 */

use App\Data\GuestDetails;
use App\Data\StayPeriod;
use App\Enums\Payment\PaymentMethod;
use App\Exceptions\Domain\PromotionUnavailable;
use App\Models\AccommodationType;
use App\Models\User;
use App\Services\Reservation\ReservationService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Str;

[, $typeId, $userId, $code, $checkIn, $checkOut, $startAt] = $argv;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$type = AccommodationType::query()->findOrFail((int) $typeId);
$user = User::query()->findOrFail((int) $userId);
$period = StayPeriod::fromDates($checkIn, $checkOut, $type->branch->today());

while ((int) (microtime(true) * 1000) < (int) $startAt) {
    usleep(200);
}

try {
    app(ReservationService::class)->book($user, $type, $period, 2, 1, new GuestDetails('Race', 'race@example.com', '0912345678'),
        PaymentMethod::PayAtBranch, (string) Str::uuid(), promotionCode: $code);
    echo 'REDEEMED';
} catch (PromotionUnavailable) {
    echo 'REFUSED';
}
