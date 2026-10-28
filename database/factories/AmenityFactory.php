<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\Branch\AmenityScope;
use App\Models\Amenity;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<Amenity> */
class AmenityFactory extends Factory
{
    public function definition(): array
    {
        $name = ucfirst(fake()->unique()->words(2, true));

        return ['name' => $name, 'slug' => Str::slug($name), 'icon' => null, 'scope' => AmenityScope::Both];
    }
}
