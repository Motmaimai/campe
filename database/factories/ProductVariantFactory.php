<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<ProductVariant> */
class ProductVariantFactory extends Factory
{
    public function definition(): array
    {
        return [
            'product_id' => Product::factory(),
            'name' => 'Regular',
            'sku' => 'SKU-'.Str::upper(Str::random(8)),
            'price' => '45000.00',
            'is_default' => true,
            'is_active' => true,
        ];
    }
}
