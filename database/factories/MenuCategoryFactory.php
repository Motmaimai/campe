<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\MenuCategory;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<MenuCategory> */
class MenuCategoryFactory extends Factory
{
    public function definition(): array
    {
        $name = ucfirst(fake()->unique()->word()).' drinks';

        return ['name' => $name, 'slug' => Str::slug($name), 'sort_order' => 0, 'is_active' => true];
    }
}
