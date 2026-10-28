<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\Accommodation\AccommodationKind;
use App\Enums\Accommodation\AccommodationStatus;
use App\Models\AccommodationType;
use App\Models\AccommodationUnit;
use App\Models\Branch;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<AccommodationType> */
class AccommodationTypeFactory extends Factory
{
    public function definition(): array
    {
        $name = 'Pine Cabin '.Str::upper(Str::random(3));

        return [
            'branch_id' => Branch::factory(),
            'name' => $name,
            'slug' => Str::slug($name),
            'kind' => AccommodationKind::Cabin,
            'status' => AccommodationStatus::Active,
            'description' => fake()->sentence(),
            'max_guests' => 2,
            'base_price' => '1000000.00',
        ];
    }

    /** Create N active units for the type. */
    public function withUnits(int $count): static
    {
        return $this->afterCreating(function (AccommodationType $type) use ($count): void {
            for ($i = 1; $i <= $count; $i++) {
                AccommodationUnit::factory()->for($type)->create(['code' => sprintf('U%02d', $i), 'name' => "{$type->name} #{$i}"]);
            }
        });
    }
}
