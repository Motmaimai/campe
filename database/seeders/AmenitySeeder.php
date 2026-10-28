<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\Branch\AmenityScope;
use App\Models\Amenity;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/** Master list of amenities. Idempotent; safe in production. Icons are Heroicon names. */
final class AmenitySeeder extends Seeder
{
    private const AMENITIES = [
        ['Specialty coffee bar', 'heroicon-o-fire', AmenityScope::Branch],
        ['Campfire area', 'heroicon-o-fire', AmenityScope::Branch],
        ['BBQ grill', 'heroicon-o-cake', AmenityScope::Both],
        ['Free parking', 'heroicon-o-truck', AmenityScope::Branch],
        ['Wi-Fi', 'heroicon-o-wifi', AmenityScope::Both],
        ['Shared bathrooms', 'heroicon-o-home-modern', AmenityScope::Branch],
        ['Hot shower', 'heroicon-o-sparkles', AmenityScope::Both],
        ['Private bathroom', 'heroicon-o-home', AmenityScope::Accommodation],
        ['Pet friendly', 'heroicon-o-heart', AmenityScope::Both],
        ['Hiking trails', 'heroicon-o-map', AmenityScope::Branch],
        ['Lake or river access', 'heroicon-o-globe-asia-australia', AmenityScope::Branch],
        ['Stargazing deck', 'heroicon-o-star', AmenityScope::Branch],
        ['Gear rental', 'heroicon-o-wrench-screwdriver', AmenityScope::Branch],
        ['Kids play area', 'heroicon-o-face-smile', AmenityScope::Branch],
        ['Heater', 'heroicon-o-sun', AmenityScope::Accommodation],
        ['Air conditioning', 'heroicon-o-cloud', AmenityScope::Accommodation],
        ['Mountain view', 'heroicon-o-photo', AmenityScope::Accommodation],
        ['Breakfast included', 'heroicon-o-cake', AmenityScope::Accommodation],
        ['Power outlet', 'heroicon-o-bolt', AmenityScope::Accommodation],
    ];

    public function run(): void
    {
        foreach (self::AMENITIES as [$name, $icon, $scope]) {
            Amenity::query()->updateOrCreate(['slug' => Str::slug($name)], ['name' => $name, 'icon' => $icon, 'scope' => $scope]);
        }
    }
}
