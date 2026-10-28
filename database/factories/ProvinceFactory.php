<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\Geography\ProvinceType;
use App\Enums\Geography\Region;
use App\Models\Province;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<Province> */
class ProvinceFactory extends Factory
{
    public function definition(): array
    {
        $name = 'Test Province '.Str::upper(Str::random(5));

        return [
            'code' => fake()->unique()->numerify('##'),
            'name' => $name,
            'slug' => Str::slug($name),
            'type' => ProvinceType::Province,
            'region' => fake()->randomElement(Region::cases()),
            'sort_order' => 0,
        ];
    }
}
