<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\MenuCategory;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

final class MenuCategorySeeder extends Seeder
{
    private const CATEGORIES = [
        ['Vietnamese coffee', 'Cà phê Việt', 'Robusta và arabica Tây Nguyên, pha theo cách truyền thống.'],
        ['Espresso & brew bar', 'Espresso & pha thủ công', 'Đồ uống espresso, pour-over và cold brew.'],
        ['Tea & infusions', 'Trà & thảo mộc', 'Trà vùng cao và trà thảo mộc.'],
        ['Non-coffee', 'Không cà phê', 'Sô-cô-la, nước ép và sinh tố.'],
        ['Campfire snacks', 'Món ăn vặt bên lửa trại', 'Món nhỏ để chia sẻ quanh đống lửa.'],
    ];

    public function run(): void
    {
        // The English name is only the stable slug key; the displayed name is Vietnamese.
        foreach (self::CATEGORIES as $i => [$key, $name, $description]) {
            MenuCategory::query()->updateOrCreate(['slug' => Str::slug($key)], ['name' => $name, 'description' => $description, 'sort_order' => $i]);
        }
    }
}
