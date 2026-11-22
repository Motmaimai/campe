<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\Accommodation\AccommodationKind;
use App\Enums\Accommodation\AccommodationStatus;
use App\Enums\Accommodation\AccommodationUnitStatus;
use App\Enums\Branch\BranchStatus;
use App\Enums\Branch\BranchType;
use App\Enums\Experience\HotspotKind;
use App\Enums\Experience\SceneEnvironment;
use App\Enums\Experience\SceneStatus;
use App\Models\AccommodationType;
use App\Models\Branch;
use App\Models\BranchMenuItem;
use App\Models\BranchScene;
use App\Models\MenuCategory;
use App\Models\Product;
use App\Models\Province;
use App\Services\Branch\ProvinceService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

final class HaiHoaBranchSeeder extends Seeder
{
    public const SLUG = 'campe-hai-hoa';

    private const ASSET_PATH = 'branches/campe-hai-hoa/pa05';

    private const PHOTOS = [
        'tong-the.jpg' => 'Phối cảnh tổng thể Campe Hải Hòa',
        'khu-dich-vu.jpg' => 'Phối cảnh khu ngồi có mái và tường bao thấp',
        'nha-chu-a.jpg' => 'Phối cảnh khu cà phê chữ A 6 × 12 m',
        'bar-va-wc.jpg' => 'Phương án cải tạo nhà tôn thành bar và WC nam, nữ',
        'safari-tham-khao.jpg' => 'Tham khảo mái safari, nằm ngoài mặt bằng PA-05',
    ];

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Seeder Campe Hải Hòa chứa giá và thực đơn mẫu. Chỉ chạy ngoài production.');
        }

        $this->installAssets();

        if (Branch::query()->where('slug', self::SLUG)->exists()) {
            $this->command?->info('Campe Hải Hòa đã tồn tại. Giữ nguyên dữ liệu đã chỉnh sửa.');

            return;
        }

        if (! Province::query()->where('code', '38')->exists()) {
            $this->call(ProvinceSeeder::class);
        }
        if (MenuCategory::query()->whereIn('slug', ['vietnamese-coffee', 'tea-infusions'])->count() !== 2) {
            $this->call(MenuCategorySeeder::class);
        }

        DB::transaction(function (): void {
            $branch = new Branch;
            $branch->forceFill([
                'slug' => self::SLUG,
                'name' => 'Campe Hải Hòa',
                'province_id' => Province::query()->where('code', '38')->firstOrFail()->id,
                'address' => 'Bãi biển Hải Hòa, Nghi Sơn',
                'google_maps_url' => 'https://maps.app.goo.gl/65YRtRdxKR9YN9Rb9',
                'timezone' => 'Asia/Ho_Chi_Minh',
                'type' => BranchType::CampingCoffee,
                'status' => BranchStatus::TemporarilyClosed,
                'tagline' => 'Cắm trại và cà phê bên biển Hải Hòa',
                'description' => 'Xem trước Campe Hải Hòa theo phương án PA-05. Mặt bằng gồm bốn bungalow, khu cà phê chữ A, bar, WC nam/nữ và khu ngồi có mái. Hình ảnh và mô hình 3D là phối cảnh thiết kế. Giá, sức chứa và thực đơn trên trang là dữ liệu mẫu.',
                'cover_image_path' => self::ASSET_PATH.'/anh-bia.jpg',
                'check_in_time' => '14:00:00',
                'check_out_time' => '12:00:00',
                'accepts_reservations' => false,
                'accepts_orders' => false,
                'offers_site_delivery' => false,
                'is_featured' => true,
            ])->save();

            foreach (range(0, 6) as $day) {
                $branch->openingHours()->create(['day_of_week' => $day, 'is_closed' => true]);
            }
            foreach (self::PHOTOS as $file => $caption) {
                $branch->images()->create([
                    'path' => self::ASSET_PATH.'/'.$file,
                    'alt_text' => $caption,
                    'caption' => $caption,
                    'sort_order' => array_search($file, array_keys(self::PHOTOS), true),
                ]);
            }

            $type = $this->bungalows($branch);
            $this->menu($branch);
            $this->scene($branch, $type);
        });

        app(ProvinceService::class)->flush();
    }

    private function installAssets(): void
    {
        $disk = Storage::disk('public');
        $files = [...array_keys(self::PHOTOS), 'anh-bia.jpg', 'bungalow-phoi-canh.jpg', 'campe-hai-hoa-pa05.glb'];

        foreach ($files as $file) {
            $path = self::ASSET_PATH.'/'.$file;
            if ($disk->exists($path)) {
                continue;
            }

            $source = fopen(__DIR__.'/assets/hai-hoa/'.$file, 'rb');
            if ($source === false) {
                throw new RuntimeException("Thiếu tài nguyên Campe Hải Hòa: {$file}");
            }

            try {
                if (! $disk->put($path, $source, 'public')) {
                    throw new RuntimeException("Không thể lưu tài nguyên Campe Hải Hòa: {$file}");
                }
            } finally {
                fclose($source);
            }
        }
    }

    private function bungalows(Branch $branch): AccommodationType
    {
        $type = $branch->accommodationTypes()->create([
            'slug' => 'bungalow-pa05',
            'name' => 'Bungalow PA-05',
            'kind' => AccommodationKind::Bungalow,
            'status' => AccommodationStatus::Active,
            'description' => 'Phương án bungalow 6 × 3 m, hiên riêng 6 × 1 m và WC trong căn. Bố trí giường và mức giá là dữ liệu mẫu.',
            'max_guests' => 2,
            'bed_configuration' => 'Dự kiến 1 giường đôi',
            'size_sqm' => 18,
            'base_price' => '890000.00',
            'cover_image_path' => self::ASSET_PATH.'/bungalow-phoi-canh.jpg',
            'gallery_image_paths' => [self::ASSET_PATH.'/tong-the.jpg'],
        ]);

        foreach (range(1, 4) as $number) {
            $type->units()->create([
                'code' => 'B'.$number,
                'name' => 'Bungalow '.$number,
                'status' => AccommodationUnitStatus::Active,
            ]);
        }

        return $type;
    }

    private function menu(Branch $branch): void
    {
        $drinks = [
            ['ca-phe-sua-da', 'Cà phê sữa đá', 'vietnamese-coffee', '39000.00'],
            ['bac-xiu', 'Bạc xỉu', 'vietnamese-coffee', '45000.00'],
            ['tra-chanh-sa', 'Trà chanh sả', 'tea-infusions', '49000.00'],
        ];
        $categories = MenuCategory::query()->whereIn('slug', array_column($drinks, 2))->pluck('id', 'slug');

        foreach ($drinks as $index => [$slug, $name, $category, $price]) {
            $product = new Product;
            $product->forceFill([
                'slug' => self::SLUG.'-'.$slug,
                'name' => $name,
                'branch_id' => $branch->id,
                'menu_category_id' => $categories[$category],
                'description' => 'Món và giá tham khảo cho thực đơn khai trương.',
                'is_active' => true,
                'sort_order' => $index,
            ])->save();
            $product->variants()->create([
                'sku' => 'HAI-HOA-'.strtoupper($slug),
                'name' => 'Ly tiêu chuẩn',
                'price' => $price,
                'is_default' => true,
                'is_active' => true,
            ]);

            $item = new BranchMenuItem;
            $item->forceFill(['product_id' => $product->id, 'is_available' => true, 'sort_order' => $index]);
            $branch->menuItems()->save($item);
        }
    }

    private function scene(Branch $branch, AccommodationType $type): void
    {
        /** @var BranchScene $scene */
        $scene = $branch->scene()->create([
            'status' => SceneStatus::Published,
            'environment' => SceneEnvironment::Coastal,
            'is_demonstration' => true,
            'model_path' => self::ASSET_PATH.'/campe-hai-hoa-pa05.glb',
            'model_attribution' => 'Phối cảnh Campe Hải Hòa dựa trên mặt bằng PA-05 của Campe.',
            'camera_x' => 36,
            'camera_y' => 42,
            'camera_z' => 47,
        ]);

        // PA-05 coordinates in metres, origin at rear left. GLB centres the 18 × 45 m plot.
        $points = [
            [HotspotKind::Trail, 'Cổng Campe Hải Hòa', 'Lối vào từ phía trước khu đất, nối vào trục đi bộ rộng 2,5 m.', 9, 43.9],
            [HotspotKind::Coffee, 'Khu cà phê chữ A', 'Không gian mở 6 × 12 m, cao đỉnh 4 m theo phương án.', 3.75, 15],
            [HotspotKind::Coffee, 'Quầy bar tôn đỏ', 'Quầy phục vụ 6 × 3 m trong khối nhà tôn cải tạo.', 6, 1.5],
            [HotspotKind::Facility, 'WC Nam và WC Nữ', 'Hai khoang riêng, mỗi khoang 1,5 × 3 m theo bản vẽ.', 1.5, 1.5],
            [HotspotKind::Facility, 'Khu ngồi có mái', 'Khu ngồi mở 9 × 6 m, tường bao thấp và lối vào giữa.', 13.5, 3],
        ];
        foreach ($points as $index => [$kind, $label, $description, $x, $z]) {
            $scene->hotspots()->create([
                'kind' => $kind, 'label' => $label, 'description' => $description,
                'position_x' => $x - 9, 'position_y' => 0, 'position_z' => $z - 22.5, 'sort_order' => $index,
            ]);
        }

        foreach ($type->units as $index => $unit) {
            $scene->hotspots()->create([
                'kind' => HotspotKind::Accommodation,
                'label' => $unit->name,
                'description' => 'Căn 18 m² với hiên 6 m² theo mặt bằng PA-05.',
                'position_x' => 5.25,
                'position_y' => 0,
                'position_z' => -10 + 7 * $index,
                'accommodation_type_id' => $type->id,
                'accommodation_unit_id' => $unit->id,
                'sort_order' => count($points) + $index,
            ]);
        }
    }
}
