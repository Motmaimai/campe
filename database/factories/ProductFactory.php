<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\MenuCategory;
use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<Product> */
class ProductFactory extends Factory
{
    public function definition(): array
    {
        $name = ucfirst(fake()->unique()->words(2, true)).' Coffee';

        return [
            'menu_category_id' => MenuCategory::factory(),
            'branch_id' => null,
            'name' => $name,
            'slug' => Str::slug($name).'-'.Str::lower(Str::random(4)),
            'description' => fake()->sentence(),
            'is_active' => true,
        ];
    }

    /** @param array<string, string> $variants name => price */
    public function withVariants(array $variants = ['Regular' => '45000.00']): static
    {
        return $this->afterCreating(function (Product $product) use ($variants): void {
            $first = true;
            foreach ($variants as $name => $price) {
                ProductVariant::factory()->for($product)->create(['name' => $name, 'price' => $price, 'is_default' => $first]);
                $first = false;
            }
        });
    }
}
