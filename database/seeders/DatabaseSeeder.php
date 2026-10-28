<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;

final class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // Master data — idempotent and safe in every environment.
        $this->call([ProvinceSeeder::class, AmenitySeeder::class, MenuCategorySeeder::class]);

        // Demonstration branches, menus, scenes and accounts — never in production.
        if (! app()->isProduction()) {
            $this->call(DemoSeeder::class);
        }
    }
}
