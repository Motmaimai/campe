<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\AccommodationRate;
use App\Models\AccommodationType;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<AccommodationRate> */
class AccommodationRateFactory extends Factory
{
    public function definition(): array
    {
        return [
            'accommodation_type_id' => AccommodationType::factory(),
            'name' => 'Peak season',
            'starts_on' => now()->addDays(10)->toDateString(),
            'ends_on' => now()->addDays(20)->toDateString(),
            'nightly_price' => '1500000.00',
            'weekdays' => null,
            'priority' => 10,
        ];
    }
}
