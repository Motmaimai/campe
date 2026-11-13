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
        ['Specialty coffee bar', 'Quầy cà phê đặc sản', 'heroicon-o-fire', AmenityScope::Branch],
        ['Campfire area', 'Khu lửa trại', 'heroicon-o-fire', AmenityScope::Branch],
        ['BBQ grill', 'Bếp nướng BBQ', 'heroicon-o-cake', AmenityScope::Both],
        ['Free parking', 'Bãi đỗ xe miễn phí', 'heroicon-o-truck', AmenityScope::Branch],
        ['Wi-Fi', 'Wi-Fi', 'heroicon-o-wifi', AmenityScope::Both],
        ['Shared bathrooms', 'Nhà vệ sinh chung', 'heroicon-o-home-modern', AmenityScope::Branch],
        ['Hot shower', 'Nước nóng', 'heroicon-o-sparkles', AmenityScope::Both],
        ['Private bathroom', 'Phòng tắm riêng', 'heroicon-o-home', AmenityScope::Accommodation],
        ['Pet friendly', 'Cho phép thú cưng', 'heroicon-o-heart', AmenityScope::Both],
        ['Hiking trails', 'Đường mòn đi bộ', 'heroicon-o-map', AmenityScope::Branch],
        ['Lake or river access', 'Gần hồ hoặc suối', 'heroicon-o-globe-asia-australia', AmenityScope::Branch],
        ['Stargazing deck', 'Sàn ngắm sao', 'heroicon-o-star', AmenityScope::Branch],
        ['Gear rental', 'Cho thuê đồ cắm trại', 'heroicon-o-wrench-screwdriver', AmenityScope::Branch],
        ['Kids play area', 'Khu vui chơi trẻ em', 'heroicon-o-face-smile', AmenityScope::Branch],
        ['Heater', 'Máy sưởi', 'heroicon-o-sun', AmenityScope::Accommodation],
        ['Air conditioning', 'Điều hòa', 'heroicon-o-cloud', AmenityScope::Accommodation],
        ['Mountain view', 'View núi', 'heroicon-o-photo', AmenityScope::Accommodation],
        ['Breakfast included', 'Bao gồm bữa sáng', 'heroicon-o-cake', AmenityScope::Accommodation],
        ['Power outlet', 'Ổ cắm điện', 'heroicon-o-bolt', AmenityScope::Accommodation],
    ];

    public function run(): void
    {
        // The English name is only the stable slug key; the displayed name is Vietnamese.
        foreach (self::AMENITIES as [$key, $name, $icon, $scope]) {
            Amenity::query()->updateOrCreate(['slug' => Str::slug($key)], ['name' => $name, 'icon' => $icon, 'scope' => $scope]);
        }
    }
}
