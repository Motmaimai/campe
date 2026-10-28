<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\Payment\PaymentMethod;
use App\Enums\Reservation\ReservationStatus;
use App\Models\AccommodationType;
use App\Models\Reservation;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * Raw reservation rows for read-side tests (dashboards, policies).
 * Booking behaviour must be tested through ReservationService.
 *
 * @extends Factory<Reservation>
 */
class ReservationFactory extends Factory
{
    public function definition(): array
    {
        $checkIn = now()->addDays(7)->startOfDay();

        return [
            'code' => 'R'.Str::upper(Str::random(7)),
            'accommodation_type_id' => AccommodationType::factory(),
            'branch_id' => fn (array $a) => AccommodationType::find($a['accommodation_type_id'])->branch_id,
            'user_id' => User::factory(),
            'check_in' => $checkIn->toDateString(),
            'check_out' => $checkIn->copy()->addDays(2)->toDateString(),
            'nights' => 2,
            'quantity' => 1,
            'guests' => 2,
            'status' => ReservationStatus::Confirmed,
            'payment_method' => PaymentMethod::PayAtBranch,
            'guest_name' => fake()->name(),
            'guest_email' => fake()->safeEmail(),
            'guest_phone' => '0912345678',
            'currency' => 'VND',
            'subtotal' => '2000000.00',
            'discount_total' => '0.00',
            'total' => '2000000.00',
            'confirmed_at' => now(),
            'idempotency_key' => (string) Str::uuid(),
        ];
    }
}
