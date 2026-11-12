<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\Accommodation\AccommodationKind;
use App\Enums\Accommodation\AccommodationStatus;
use App\Enums\Branch\BranchStatus;
use App\Enums\Branch\BranchType;
use App\Enums\Experience\HotspotKind;
use App\Enums\Experience\SceneEnvironment;
use App\Enums\Experience\SceneStatus;
use App\Enums\Menu\ModifierSelection;
use App\Enums\User\UserRole;
use App\Models\AccommodationRate;
use App\Models\AccommodationType;
use App\Models\AccommodationUnit;
use App\Models\Amenity;
use App\Models\Branch;
use App\Models\BranchMenuItem;
use App\Models\BranchScene;
use App\Models\HeroBanner;
use App\Models\MenuCategory;
use App\Models\ModifierGroup;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Province;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * DEMONSTRATION DATA ONLY. Fictional branches, menus and accounts for local
 * development and review. Refuses to run in production. All demo accounts
 * use the password "password".
 */
final class DemoSeeder extends Seeder
{
    private const BRANCHES = [
        [
            'name' => 'Campe Đà Lạt Pine Hill', 'province' => '68', 'type' => BranchType::GlampingResort,
            'tagline' => 'Lều glamping dưới tán thông, ly arabica cao nguyên lúc bình minh.',
            'address' => 'Đồi Thông, cao nguyên Đà Lạt', 'lat' => 11.9404, 'lng' => 108.4583,
            'environment' => SceneEnvironment::PineHighland, 'featured' => true,
            'exclusive' => ['artichoke-pandan-tea', 'Trà atiso lá dứa', 'Tea & infusions', '39000.00'],
        ],
        [
            'name' => 'Campe Sa Pa Cloud Valley', 'province' => '15', 'type' => BranchType::CampingCoffee,
            'tagline' => 'Nhà gỗ bên ruộng bậc thang, mây trôi ngang thung lũng.',
            'address' => 'Thung Lũng Mây, Sa Pa', 'lat' => 22.3364, 'lng' => 103.8438,
            'environment' => SceneEnvironment::PineHighland, 'featured' => true,
            'exclusive' => ['wild-apple-cider', 'Nước táo mèo ủ lạnh', 'Non-coffee', '49000.00'],
        ],
        [
            'name' => 'Campe Mộc Châu Tea Meadow', 'province' => '14', 'type' => BranchType::CampingCoffee,
            'tagline' => 'Bãi cắm lều giữa đồi chè, trà xanh nóng bên đống lửa.',
            'address' => 'Đồi Chè, cao nguyên Mộc Châu', 'lat' => 20.8486, 'lng' => 104.6375,
            'environment' => SceneEnvironment::Riverside, 'featured' => false,
            'exclusive' => null,
        ],
        [
            'name' => 'Campe Phú Quốc Sand Dunes', 'province' => '91', 'type' => BranchType::GlampingResort,
            'tagline' => 'Nhà vòm lộng gió biển, cà phê muối và hoàng hôn trên đồi cát.',
            'address' => 'Đồi Cát, đảo Phú Quốc', 'lat' => 10.2899, 'lng' => 103.9840,
            'environment' => SceneEnvironment::Coastal, 'featured' => true,
            'exclusive' => ['salted-cream-coffee', 'Cà phê muối', 'Vietnamese coffee', '45000.00'],
        ],
        [
            'name' => 'Campe Ba Vì Forest Garden', 'province' => '01', 'type' => BranchType::CoffeeGarden,
            'tagline' => 'Vườn cà phê trong rừng, cách Hà Nội một giờ, có nhà gỗ cuối tuần.',
            'address' => 'Vườn Rừng, Ba Vì', 'lat' => 21.0827, 'lng' => 105.3700,
            'environment' => SceneEnvironment::Riverside, 'featured' => false,
            'exclusive' => null,
        ],
    ];

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('DemoSeeder must never run in production.');
        }

        $products = $this->sharedCatalog();

        $branches = [];
        foreach (self::BRANCHES as $i => $spec) {
            $branches[] = $this->branch($spec, $i, $products);
        }

        $this->accounts($branches);
        $this->banners();
    }

    /**
     * Two illustrated demo banners (drawn with GD — no stock photos), so the
     * homepage carousel can be reviewed. Replace them with real photography in the admin.
     */
    private function banners(): void
    {
        // GD is often disabled on Windows PHP builds; banners are optional demo content.
        if (! function_exists('imagecreatetruecolor')) {
            $this->command?->warn('PHP GD extension not enabled: skipping demo banners (add them in Admin → Homepage banners).');

            return;
        }

        $slides = [
            ['demo-dalat', 'Dữ liệu demo · Mùa săn mây', 'Săn mây Đà Lạt, ngủ giữa rừng thông', 'Lều glamping có lò sưởi, cà phê Arabica Cầu Đất pha phin mỗi sáng.', 'Xem chỗ trống', '/branches/campe-da-lat-pine-hill/rooms', [[0xF3, 0xE3, 0xCF], [0x2F, 0x5D, 0x46], [0x7F, 0x9F, 0x86]]],
            ['demo-phuquoc', 'Dữ liệu demo · Glamping biển', 'Hoàng hôn trên đồi cát Phú Quốc', 'Nhà vòm hướng biển, cà phê muối và lửa trại trên cát.', 'Khám phá điểm đến', '/branches/campe-phu-quoc-sand-dunes', [[0xE9, 0xC9, 0xA9], [0x3A, 0x4A, 0x35], [0xB7, 0xA5, 0x8F]]],
        ];

        foreach ($slides as $i => [$key, $eyebrow, $title, $subtitle, $cta, $url, $palette]) {
            $path = "banners/{$key}.jpg";
            if (! Storage::disk('public')->exists($path)) {
                Storage::disk('public')->put($path, $this->drawLandscape($palette, $i));
            }

            HeroBanner::query()->updateOrCreate(['image_path' => $path], [
                'eyebrow' => $eyebrow,
                'title' => $title,
                'subtitle' => $subtitle,
                'image_alt' => 'Hình minh họa phong cảnh khu cắm trại (dữ liệu demo)',
                'cta_label' => $cta,
                'cta_url' => $url,
                'is_active' => true,
                'sort_order' => $i,
            ]);
        }
    }

    /** @param array{0: array{int,int,int}, 1: array{int,int,int}, 2: array{int,int,int}} $palette sky, forest, ridge */
    private function drawLandscape(array $palette, int $seed): string
    {
        [$sky, $forest, $ridge] = $palette;
        $w = 2400;
        $h = 1000;
        $img = imagecreatetruecolor($w, $h);

        for ($y = 0; $y < $h; $y++) {
            $t = $y / $h;
            $color = imagecolorallocate($img, (int) ($sky[0] * (1 - $t * .25)), (int) ($sky[1] * (1 - $t * .2)), (int) ($sky[2] * (1 - $t * .1)));
            imageline($img, 0, $y, $w, $y, $color);
        }

        imagefilledellipse($img, 1650 + $seed * 200, 330, 230, 230, imagecolorallocatealpha($img, 255, 247, 234, 30));

        $layers = [[$ridge, 560, 170, 7], [[(int) (($ridge[0] + $forest[0]) / 2), (int) (($ridge[1] + $forest[1]) / 2), (int) (($ridge[2] + $forest[2]) / 2)], 690, 140, 5], [$forest, 820, 80, 9]];
        mt_srand(40 + $seed);
        foreach ($layers as [$rgb, $base, $amp, $peaks]) {
            $points = [0, $h, 0, $base];
            $steps = $peaks * 4;
            for ($s = 0; $s <= $steps; $s++) {
                $points[] = (int) ($w * $s / $steps);
                $points[] = (int) ($base - abs(sin($s / 4 * M_PI) * .6 + (mt_rand(0, 1000) / 1000 - .5) * .8) * $amp);
            }
            array_push($points, $w, $h);
            imagefilledpolygon($img, $points, imagecolorallocate($img, ...$rgb));
        }

        $tree = imagecolorallocate($img, max(0, $forest[0] - 15), max(0, $forest[1] - 20), max(0, $forest[2] - 15));
        for ($i = 0; $i < 46; $i++) {
            $x = mt_rand(0, $w);
            $th = mt_rand(110, 230);
            $y = mt_rand(860, 960);
            imagefilledpolygon($img, [$x, $y - $th, (int) ($x - $th * .28), $y, (int) ($x + $th * .28), $y], $tree);
        }
        mt_srand();

        imagefilledpolygon($img, [1100, 960, 1200, 780, 1300, 960], imagecolorallocate($img, 244, 236, 220));
        imagefilledpolygon($img, [1180, 960, 1200, 870, 1220, 960], imagecolorallocate($img, 200, 121, 63));

        ob_start();
        imagejpeg($img, null, 82);
        imagedestroy($img);

        return (string) ob_get_clean();
    }

    /** @param list<Product> $products */
    private function branch(array $spec, int $index, array $products): Branch
    {
        $province = Province::query()->where('code', $spec['province'])->firstOrFail();

        $branch = Branch::query()->firstOrNew(['slug' => Str::slug($spec['name'])]);
        $branch->forceFill([
            'province_id' => $province->id,
            'name' => $spec['name'],
            'slug' => Str::slug($spec['name']),
            'type' => $spec['type'],
            'status' => BranchStatus::Active,
            'tagline' => $spec['tagline'],
            'description' => "{$spec['tagline']} Đây là điểm đến demo dùng để xem trước nền tảng Campe; thông tin mang tính minh họa, không mô tả một địa điểm có thật.",
            'address' => $spec['address'],
            'ward' => null,
            'latitude' => $spec['lat'],
            'longitude' => $spec['lng'],
            'phone' => '1900 0000',
            'email' => 'demo@campe.test',
            'timezone' => 'Asia/Ho_Chi_Minh',
            'check_in_time' => '14:00:00',
            'check_out_time' => '12:00:00',
            'reservation_policy' => "Nhận phòng từ 14:00, trả phòng trước 12:00.\nGiữ yên lặng từ 22:00 – 06:00.\nChỉ đốt lửa trại tại các hố lửa được đánh dấu.",
            'cancellation_policy' => 'Hủy miễn phí trước giờ nhận phòng 48 tiếng. Hủy muộn hơn hoặc không đến sẽ tính phí đêm đầu tiên.',
            'free_cancellation_hours' => 48,
            'accepts_reservations' => true,
            'accepts_orders' => true,
            'offers_site_delivery' => $spec['type'] === BranchType::GlampingResort,
            'is_featured' => $spec['featured'],
            'sort_order' => $index,
        ])->save();

        for ($day = 0; $day <= 6; $day++) {
            $branch->openingHours()->updateOrCreate(['day_of_week' => $day], [
                'opens_at' => '06:30:00', 'closes_at' => $day === 5 || $day === 6 ? '23:00:00' : '22:00:00', 'is_closed' => false,
            ]);
        }

        $branch->amenities()->sync(Amenity::query()->forBranches()->inRandomOrder()->limit(7)->pluck('id'));

        $types = $this->accommodation($branch, $spec['type']);
        $this->menu($branch, $products, $spec['exclusive']);
        $this->scene($branch, $spec['environment'], $types);

        return $branch;
    }

    /** @return list<AccommodationType> */
    private function accommodation(Branch $branch, BranchType $type): array
    {
        $catalog = match ($type) {
            BranchType::GlampingResort => [
                ['bell-glamping-tent', 'Lều chuông glamping', AccommodationKind::GlampingTent, 2, '1350000.00', 6, '1 giường đôi lớn', 20],
                ['family-safari-tent', 'Lều safari gia đình', AccommodationKind::GlampingTent, 4, '2100000.00', 3, '1 giường đôi + 2 giường đơn', 32],
                ['sky-dome', 'Nhà vòm ngắm sao', AccommodationKind::Dome, 2, '2450000.00', 2, '1 giường King', 24],
            ],
            BranchType::CoffeeGarden => [
                ['forest-cabin', 'Nhà gỗ trong rừng', AccommodationKind::Cabin, 3, '1650000.00', 3, '1 giường đôi + 1 sofa giường', 26],
            ],
            default => [
                ['bring-your-own-tent-pitch', 'Bãi cắm lều tự mang', AccommodationKind::TentPitch, 4, '250000.00', 12, null, 16],
                ['pine-cabin', 'Nhà gỗ thông', AccommodationKind::Cabin, 2, '1200000.00', 4, '1 giường đôi', 18],
                ['family-bungalow', 'Bungalow gia đình', AccommodationKind::Bungalow, 5, '2300000.00', 2, '2 giường đôi', 38],
            ],
        };

        $accommodationAmenities = Amenity::query()->forAccommodation()->pluck('id');
        $types = [];

        foreach ($catalog as $i => [$slug, $name, $kind, $guests, $price, $units, $beds, $size]) {
            $accommodation = AccommodationType::query()->firstOrNew(['branch_id' => $branch->id, 'slug' => $slug]);
            $accommodation->forceFill([
                'branch_id' => $branch->id,
                'name' => $name,
                'slug' => $slug,
                'kind' => $kind,
                'status' => AccommodationStatus::Active,
                'description' => "{$name} có chăn ga, đèn ấm và hiên gỗ riêng. Thông tin demo.",
                'max_guests' => $guests,
                'bed_configuration' => $beds,
                'size_sqm' => $size,
                'base_price' => $price,
                'sort_order' => $i,
            ])->save();

            $accommodation->amenities()->sync($accommodationAmenities->shuffle()->take(4));

            for ($u = 1; $u <= $units; $u++) {
                AccommodationUnit::query()->updateOrCreate(
                    ['accommodation_type_id' => $accommodation->id, 'code' => sprintf('%s-%02d', Str::upper(Str::substr(Str::slug($slug, ''), 0, 3)), $u)],
                    ['name' => "{$name} {$u}"],
                );
            }

            AccommodationRate::query()->updateOrCreate(
                ['accommodation_type_id' => $accommodation->id, 'name' => 'Đêm cuối tuần'],
                [
                    'starts_on' => now()->startOfYear()->toDateString(),
                    'ends_on' => now()->addYears(2)->endOfYear()->toDateString(),
                    'nightly_price' => number_format((float) $price * 1.25, 2, '.', ''),
                    'weekdays' => [5, 6],
                    'priority' => 5,
                ],
            );

            $types[] = $accommodation;
        }

        return $types;
    }

    /** @return list<Product> */
    private function sharedCatalog(): array
    {
        $category = fn (string $name): int => MenuCategory::query()->where('slug', Str::slug($name))->value('id');

        $items = [
            ['ca-phe-sua-da', 'Cà phê sữa đá', 'Vietnamese coffee', 'Robusta pha phin cùng sữa đặc, dùng với đá.', ['regular' => ['Vừa', '35000.00'], 'large' => ['Lớn', '42000.00']], true],
            ['bac-xiu', 'Bạc xỉu', 'Vietnamese coffee', 'Nhiều sữa, hậu vị robusta dịu nhẹ.', ['regular' => ['Vừa', '38000.00'], 'large' => ['Lớn', '45000.00']], true],
            ['egg-coffee', 'Cà phê trứng', 'Vietnamese coffee', 'Kem trứng đánh bông trên nền cà phê đậm, kiểu Hà Nội.', ['regular' => ['Vừa', '49000.00']], false],
            ['highland-cold-brew', 'Cold brew cao nguyên', 'Espresso & brew bar', 'Arabica ủ lạnh 18 tiếng, dùng với đá.', ['regular' => ['Vừa', '55000.00'], 'large' => ['Lớn', '65000.00']], false],
            ['flat-white', 'Flat white', 'Espresso & brew bar', 'Double ristretto cùng sữa đánh mịn.', ['regular' => ['Vừa', '52000.00']], true],
            ['peach-lemongrass-tea', 'Trà đào cam sả', 'Tea & infusions', 'Hồng trà, đào và sả tươi.', ['regular' => ['Vừa', '45000.00'], 'large' => ['Lớn', '52000.00']], false],
            ['campfire-hot-chocolate', 'Sô-cô-la nóng bên lửa trại', 'Non-coffee', 'Sô-cô-la đen cùng kẹo dẻo nướng.', ['regular' => ['Vừa', '49000.00']], false],
            ['grilled-corn-sweet-potato', 'Bắp & khoai nướng than', 'Campfire snacks', 'Nướng than hoa, rưới mỡ hành.', ['sharing-plate' => ['Đĩa chia sẻ', '59000.00']], false],
        ];

        $products = [];

        foreach ($items as $i => [$key, $name, $cat, $description, $variants, $temperature]) {
            $products[] = $this->product($key, $name, $category($cat), $description, $variants, $temperature, null, $i);
        }

        return $products;
    }

    /**
     * @param  string  $key  stable identifier for slug and SKUs (names can be edited/translated freely)
     * @param  array<string, array{0: string, 1: string}>  $variants  sku-key => [name, price]
     */
    private function product(string $key, string $name, int $categoryId, string $description, array $variants, bool $temperature, ?int $branchId, int $sort): Product
    {
        $slug = $key.($branchId ? "-{$branchId}" : '');
        $product = Product::query()->firstOrNew(['slug' => $slug]);
        $product->forceFill([
            'menu_category_id' => $categoryId,
            'branch_id' => $branchId,
            'name' => $name,
            'slug' => $slug,
            'description' => $description,
            'is_active' => true,
            'sort_order' => $sort,
        ])->save();

        $first = true;
        foreach ($variants as $skuKey => [$variantName, $price]) {
            ProductVariant::query()->updateOrCreate(
                ['sku' => Str::upper(Str::substr(Str::slug($key, ''), 0, 8)).'-'.($branchId ?? 'G').'-'.Str::upper(Str::slug($skuKey, ''))],
                ['product_id' => $product->id, 'name' => $variantName, 'price' => $price, 'is_default' => $first, 'is_active' => true],
            );
            $first = false;
        }

        if ($product->modifierGroups()->doesntExist()) {
            if ($temperature) {
                $group = ModifierGroup::query()->create(['product_id' => $product->id, 'name' => 'Nhiệt độ', 'selection' => ModifierSelection::Single, 'is_required' => true, 'sort_order' => 0]);
                $group->options()->createMany([['name' => 'Đá', 'price_delta' => 0, 'sort_order' => 0], ['name' => 'Nóng', 'price_delta' => 0, 'sort_order' => 1]]);
            }

            $sugar = ModifierGroup::query()->create(['product_id' => $product->id, 'name' => 'Độ ngọt', 'selection' => ModifierSelection::Single, 'is_required' => false, 'sort_order' => 1]);
            $sugar->options()->createMany([['name' => 'Ít ngọt', 'price_delta' => 0], ['name' => 'Ngọt hơn', 'price_delta' => 0]]);

            $extras = ModifierGroup::query()->create(['product_id' => $product->id, 'name' => 'Thêm', 'selection' => ModifierSelection::Multiple, 'is_required' => false, 'max_selections' => 2, 'sort_order' => 2]);
            $extras->options()->createMany([['name' => 'Thêm shot', 'price_delta' => '10000.00'], ['name' => 'Sữa yến mạch', 'price_delta' => '12000.00']]);
        }

        return $product;
    }

    /** @param list<Product> $products */
    private function menu(Branch $branch, array $products, ?array $exclusive): void
    {
        foreach ($products as $i => $product) {
            $item = BranchMenuItem::query()->where('branch_id', $branch->id)->where('product_id', $product->id)->first() ?? new BranchMenuItem;
            $item->forceFill(['branch_id' => $branch->id, 'product_id' => $product->id, 'is_available' => true, 'sort_order' => $i])->save();
        }

        if ($exclusive !== null) {
            [$key, $name, $cat, $price] = $exclusive;
            $categoryId = MenuCategory::query()->where('slug', Str::slug($cat))->value('id');
            $product = $this->product($key, $name, $categoryId, 'Chỉ có tại điểm đến này, làm từ nguyên liệu địa phương.', ['regular' => ['Vừa', $price]], false, $branch->id, 0);

            $item = BranchMenuItem::query()->where('branch_id', $branch->id)->where('product_id', $product->id)->first() ?? new BranchMenuItem;
            $item->forceFill(['branch_id' => $branch->id, 'product_id' => $product->id, 'is_available' => true, 'sort_order' => 0])->save();
        }
    }

    /** @param list<AccommodationType> $types */
    private function scene(Branch $branch, SceneEnvironment $environment, array $types): void
    {
        $scene = BranchScene::query()->where('branch_id', $branch->id)->first() ?? new BranchScene;
        $scene->forceFill([
            'branch_id' => $branch->id,
            'status' => SceneStatus::Published,
            'is_demonstration' => true,
            'environment' => $environment,
            'camera_x' => 42, 'camera_y' => 34, 'camera_z' => 42,
        ])->save();

        $scene->hotspots()->delete();

        $fixed = [
            [HotspotKind::Reception, 'Lễ tân & nhận phòng', 'Quầy đón khách, hỗ trợ hành lý và cho thuê đồ cắm trại.', 4, 20],
            [HotspotKind::Coffee, 'Quầy cà phê Campe', 'Đặt đồ uống trực tuyến và nhận tại đây, hoặc nhờ mang tới lều.', -10, 10],
            [HotspotKind::Parking, 'Bãi đỗ xe', 'Đỗ xe miễn phí cho khách. Đi theo lối sỏi để tới lễ tân.', 22, 24],
            [HotspotKind::Viewpoint, 'Điểm ngắm bình minh', 'Đi bộ lên dốc một đoạn ngắn — đẹp nhất khoảng 05:45.', -22, -20],
            [HotspotKind::Trail, 'Đường mòn trong rừng', 'Cung đường vòng 2 km xuyên qua rừng.', -26, 4],
            [HotspotKind::Facility, 'Khu nhà tắm', 'Vòi sen nước nóng và nhà vệ sinh chung.', 14, 2],
        ];

        $sort = 0;
        foreach ($fixed as [$kind, $label, $description, $x, $z]) {
            $scene->hotspots()->create(['kind' => $kind, 'label' => $label, 'description' => $description, 'position_x' => $x, 'position_y' => 0, 'position_z' => $z, 'sort_order' => $sort++]);
        }

        $anchors = [[8, -12], [-4, -18], [20, -16]];
        foreach ($types as $i => $type) {
            [$x, $z] = $anchors[$i % count($anchors)];
            $scene->hotspots()->create([
                'kind' => HotspotKind::Accommodation,
                'label' => $type->name,
                'description' => $type->description,
                'position_x' => $x, 'position_y' => 0, 'position_z' => $z,
                'accommodation_type_id' => $type->id,
                'sort_order' => $sort++,
            ]);
        }
    }

    /** @param list<Branch> $branches */
    private function accounts(array $branches): void
    {
        $make = function (string $email, string $name, UserRole $role, ?Branch $branch = null): void {
            $user = User::query()->firstOrNew(['email' => $email]);
            $user->forceFill(['name' => $name, 'password' => Hash::make('password'), 'role' => $role, 'is_active' => true, 'email_verified_at' => now()])->save();

            if ($branch !== null) {
                $user->branches()->sync([$branch->id]);
            }
        };

        $make('super@campe.test', 'Super Admin (demo)', UserRole::SuperAdmin);
        $make('admin.dalat@campe.test', 'Đà Lạt Branch Admin (demo)', UserRole::BranchAdmin, $branches[0]);
        $make('staff.dalat@campe.test', 'Đà Lạt Barista (demo)', UserRole::BranchStaff, $branches[0]);
        $make('admin.sapa@campe.test', 'Sa Pa Branch Admin (demo)', UserRole::BranchAdmin, $branches[1]);
        $make('guest@campe.test', 'Khách Demo', UserRole::Customer);
    }
}
