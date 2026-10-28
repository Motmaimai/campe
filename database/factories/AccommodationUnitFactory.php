<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\Accommodation\AccommodationUnitStatus;
use App\Models\AccommodationType;
use App\Models\AccommodationUnit;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<AccommodationUnit> */
class AccommodationUnitFactory extends Factory
{
    public function definition(): array
    {
        return [
            'accommodation_type_id' => AccommodationType::factory(),
            'code' => 'U'.Str::upper(Str::random(4)),
            'name' => 'Unit',
            'status' => AccommodationUnitStatus::Active,
        ];
    }
}
