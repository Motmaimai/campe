<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\HeroBanner;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<HeroBanner> */
class HeroBannerFactory extends Factory
{
    public function definition(): array
    {
        return [
            'title' => 'Mùa săn mây Đà Lạt',
            'subtitle' => 'Đặt lều glamping giữa rừng thông.',
            'eyebrow' => 'Ưu đãi mùa thu',
            'image_path' => 'banners/test.jpg',
            'image_alt' => 'Lều giữa rừng thông lúc bình minh',
            'cta_label' => 'Xem chỗ ở',
            'cta_url' => '/destinations',
            'is_active' => true,
            'sort_order' => 0,
        ];
    }
}
