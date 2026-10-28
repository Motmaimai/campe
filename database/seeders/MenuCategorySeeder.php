<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\MenuCategory;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

final class MenuCategorySeeder extends Seeder
{
    private const CATEGORIES = [
        ['Vietnamese coffee', 'Robusta and arabica from the Central Highlands, brewed the traditional way.'],
        ['Espresso & brew bar', 'Espresso drinks, pour-over and cold brew.'],
        ['Tea & infusions', 'Highland teas and herbal infusions.'],
        ['Non-coffee', 'Chocolate, juices and fruit blends.'],
        ['Campfire snacks', 'Small bites to share around the fire.'],
    ];

    public function run(): void
    {
        foreach (self::CATEGORIES as $i => [$name, $description]) {
            MenuCategory::query()->updateOrCreate(['slug' => Str::slug($name)], ['name' => $name, 'description' => $description, 'sort_order' => $i]);
        }
    }
}
