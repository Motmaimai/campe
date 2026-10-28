<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\Branch\BranchStatus;
use App\Enums\Branch\BranchType;
use App\Models\Branch;
use App\Models\Province;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<Branch> */
class BranchFactory extends Factory
{
    public function definition(): array
    {
        $name = 'Campe '.fake()->unique()->city();

        return [
            'province_id' => Province::factory(),
            'name' => $name,
            'slug' => Str::slug($name).'-'.Str::lower(Str::random(4)),
            'type' => BranchType::CampingCoffee,
            'status' => BranchStatus::Active,
            'tagline' => 'Pine forest camping with slow-brewed coffee.',
            'description' => fake()->paragraph(),
            'address' => fake()->streetAddress(),
            'latitude' => fake()->latitude(10, 22),
            'longitude' => fake()->longitude(103, 109),
            'phone' => '0263'.fake()->numerify('######'),
            'email' => fake()->safeEmail(),
            'timezone' => 'Asia/Ho_Chi_Minh',
            'free_cancellation_hours' => 48,
            'accepts_reservations' => true,
            'accepts_orders' => true,
            'offers_site_delivery' => true,
            'is_featured' => false,
        ];
    }

    public function status(BranchStatus $status): static
    {
        return $this->state(fn () => ['status' => $status]);
    }
}
