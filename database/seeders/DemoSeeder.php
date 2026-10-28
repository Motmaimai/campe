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
use App\Models\MenuCategory;
use App\Models\ModifierGroup;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Province;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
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
            'tagline' => 'Glamping tents under the pines, a cup of highland arabica at dawn.',
            'address' => 'Pine Hill, Đà Lạt highlands', 'lat' => 11.9404, 'lng' => 108.4583,
            'environment' => SceneEnvironment::PineHighland, 'featured' => true,
            'exclusive' => ['Artichoke & pandan tea', 'Tea & infusions', '39000.00'],
        ],
        [
            'name' => 'Campe Sa Pa Cloud Valley', 'province' => '15', 'type' => BranchType::CampingCoffee,
            'tagline' => 'Terrace-side cabins where the clouds roll through the valley.',
            'address' => 'Cloud Valley, Sa Pa', 'lat' => 22.3364, 'lng' => 103.8438,
            'environment' => SceneEnvironment::PineHighland, 'featured' => true,
            'exclusive' => ['Wild apple cider', 'Non-coffee', '49000.00'],
        ],
        [
            'name' => 'Campe Mộc Châu Tea Meadow', 'province' => '14', 'type' => BranchType::CampingCoffee,
            'tagline' => 'Tent pitches between tea hills, fresh green tea by the campfire.',
            'address' => 'Tea Meadow, Mộc Châu plateau', 'lat' => 20.8486, 'lng' => 104.6375,
            'environment' => SceneEnvironment::Riverside, 'featured' => false,
            'exclusive' => null,
        ],
        [
            'name' => 'Campe Phú Quốc Sand Dunes', 'province' => '91', 'type' => BranchType::GlampingResort,
            'tagline' => 'Sea-breeze domes, salt coffee and sunset over the dunes.',
            'address' => 'Sand Dunes, Phú Quốc island', 'lat' => 10.2899, 'lng' => 103.9840,
            'environment' => SceneEnvironment::Coastal, 'featured' => true,
            'exclusive' => ['Salted cream coffee', 'Vietnamese coffee', '45000.00'],
        ],
        [
            'name' => 'Campe Ba Vì Forest Garden', 'province' => '01', 'type' => BranchType::CoffeeGarden,
            'tagline' => 'A forest coffee garden an hour from Hà Nội, with weekend cabins.',
            'address' => 'Forest Garden, Ba Vì', 'lat' => 21.0827, 'lng' => 105.3700,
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
            'description' => "{$spec['tagline']} This is a demonstration branch used to preview the Campe platform; its details are illustrative and do not describe a real location.",
            'address' => $spec['address'],
            'ward' => null,
            'latitude' => $spec['lat'],
            'longitude' => $spec['lng'],
            'phone' => '1900 0000',
            'email' => 'demo@campe.test',
            'timezone' => 'Asia/Ho_Chi_Minh',
            'check_in_time' => '14:00:00',
            'check_out_time' => '12:00:00',
            'reservation_policy' => "Check-in from 14:00, check-out by 12:00.\nQuiet hours 22:00 – 06:00.\nCampfires only in marked fire pits.",
            'cancellation_policy' => 'Free cancellation up to 48 hours before check-in. Later cancellations and no-shows are charged the first night.',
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
                ['Bell glamping tent', AccommodationKind::GlampingTent, 2, '1350000.00', 6, 'Queen bed', 20],
                ['Family safari tent', AccommodationKind::GlampingTent, 4, '2100000.00', 3, '1 queen + 2 singles', 32],
                ['Sky dome', AccommodationKind::Dome, 2, '2450000.00', 2, 'King bed', 24],
            ],
            BranchType::CoffeeGarden => [
                ['Forest cabin', AccommodationKind::Cabin, 3, '1650000.00', 3, 'Queen + daybed', 26],
            ],
            default => [
                ['Bring-your-own tent pitch', AccommodationKind::TentPitch, 4, '250000.00', 12, null, 16],
                ['Pine cabin', AccommodationKind::Cabin, 2, '1200000.00', 4, 'Queen bed', 18],
                ['Family bungalow', AccommodationKind::Bungalow, 5, '2300000.00', 2, '2 queens', 38],
            ],
        };

        $accommodationAmenities = Amenity::query()->forAccommodation()->pluck('id');
        $types = [];

        foreach ($catalog as $i => [$name, $kind, $guests, $price, $units, $beds, $size]) {
            $accommodation = AccommodationType::query()->firstOrNew(['branch_id' => $branch->id, 'slug' => Str::slug($name)]);
            $accommodation->forceFill([
                'branch_id' => $branch->id,
                'name' => $name,
                'slug' => Str::slug($name),
                'kind' => $kind,
                'status' => AccommodationStatus::Active,
                'description' => "{$name} with linen, lighting and a private deck. Demonstration listing.",
                'max_guests' => $guests,
                'bed_configuration' => $beds,
                'size_sqm' => $size,
                'base_price' => $price,
                'sort_order' => $i,
            ])->save();

            $accommodation->amenities()->sync($accommodationAmenities->shuffle()->take(4));

            for ($u = 1; $u <= $units; $u++) {
                AccommodationUnit::query()->updateOrCreate(
                    ['accommodation_type_id' => $accommodation->id, 'code' => sprintf('%s-%02d', Str::upper(Str::substr(Str::slug($name, ''), 0, 3)), $u)],
                    ['name' => "{$name} {$u}"],
                );
            }

            AccommodationRate::query()->updateOrCreate(
                ['accommodation_type_id' => $accommodation->id, 'name' => 'Weekend nights'],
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
            ['Cà phê sữa đá', 'Vietnamese coffee', 'Robusta phin coffee with condensed milk over ice.', ['Regular' => '35000.00', 'Large' => '42000.00'], true],
            ['Bạc xỉu', 'Vietnamese coffee', 'Milk-forward coffee with a gentle robusta finish.', ['Regular' => '38000.00', 'Large' => '45000.00'], true],
            ['Egg coffee', 'Vietnamese coffee', 'Whipped egg cream over strong coffee, Hà Nội style.', ['Regular' => '49000.00'], false],
            ['Highland cold brew', 'Espresso & brew bar', 'Arabica steeped 18 hours, served over ice.', ['Regular' => '55000.00', 'Large' => '65000.00'], false],
            ['Flat white', 'Espresso & brew bar', 'Double ristretto with silky milk.', ['Regular' => '52000.00'], true],
            ['Peach lemongrass tea', 'Tea & infusions', 'Black tea, peach and fresh lemongrass.', ['Regular' => '45000.00', 'Large' => '52000.00'], false],
            ['Campfire hot chocolate', 'Non-coffee', 'Dark chocolate with toasted marshmallow.', ['Regular' => '49000.00'], false],
            ['Grilled corn & sweet potato', 'Campfire snacks', 'Charcoal-grilled with scallion oil.', ['Sharing plate' => '59000.00'], false],
        ];

        $products = [];

        foreach ($items as $i => [$name, $cat, $description, $variants, $temperature]) {
            $products[] = $this->product($name, $category($cat), $description, $variants, $temperature, null, $i);
        }

        return $products;
    }

    /** @param array<string, string> $variants */
    private function product(string $name, int $categoryId, string $description, array $variants, bool $temperature, ?int $branchId, int $sort): Product
    {
        $product = Product::query()->firstOrNew(['slug' => Str::slug($name.($branchId ? "-{$branchId}" : ''))]);
        $product->forceFill([
            'menu_category_id' => $categoryId,
            'branch_id' => $branchId,
            'name' => $name,
            'slug' => Str::slug($name.($branchId ? "-{$branchId}" : '')),
            'description' => $description,
            'is_active' => true,
            'sort_order' => $sort,
        ])->save();

        $first = true;
        foreach ($variants as $variantName => $price) {
            ProductVariant::query()->updateOrCreate(
                ['sku' => Str::upper(Str::substr(Str::slug($name, ''), 0, 8)).'-'.($branchId ?? 'G').'-'.Str::upper(Str::slug($variantName, ''))],
                ['product_id' => $product->id, 'name' => $variantName, 'price' => $price, 'is_default' => $first, 'is_active' => true],
            );
            $first = false;
        }

        if ($product->modifierGroups()->doesntExist()) {
            if ($temperature) {
                $group = ModifierGroup::query()->create(['product_id' => $product->id, 'name' => 'Temperature', 'selection' => ModifierSelection::Single, 'is_required' => true, 'sort_order' => 0]);
                $group->options()->createMany([['name' => 'Iced', 'price_delta' => 0, 'sort_order' => 0], ['name' => 'Hot', 'price_delta' => 0, 'sort_order' => 1]]);
            }

            $sugar = ModifierGroup::query()->create(['product_id' => $product->id, 'name' => 'Sweetness', 'selection' => ModifierSelection::Single, 'is_required' => false, 'sort_order' => 1]);
            $sugar->options()->createMany([['name' => 'Less sweet', 'price_delta' => 0], ['name' => 'Extra sweet', 'price_delta' => 0]]);

            $extras = ModifierGroup::query()->create(['product_id' => $product->id, 'name' => 'Extras', 'selection' => ModifierSelection::Multiple, 'is_required' => false, 'max_selections' => 2, 'sort_order' => 2]);
            $extras->options()->createMany([['name' => 'Extra shot', 'price_delta' => '10000.00'], ['name' => 'Oat milk', 'price_delta' => '12000.00']]);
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
            [$name, $cat, $price] = $exclusive;
            $categoryId = MenuCategory::query()->where('slug', Str::slug($cat))->value('id');
            $product = $this->product($name, $categoryId, 'Only at this Campe. Made with local ingredients.', ['Regular' => $price], false, $branch->id, 0);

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
            [HotspotKind::Reception, 'Reception & check-in', 'Arrivals desk, luggage help and gear rental.', 4, 20],
            [HotspotKind::Coffee, 'Campe coffee bar', 'Order drinks online and pick up here, or have them brought to your tent.', -10, 10],
            [HotspotKind::Parking, 'Guest parking', 'Free parking for guests. Follow the gravel path to reception.', 22, 24],
            [HotspotKind::Viewpoint, 'Sunrise viewpoint', 'A short walk uphill — best light around 05:45.', -22, -20],
            [HotspotKind::Trail, 'Forest trail', 'A 2 km loop trail through the trees.', -26, 4],
            [HotspotKind::Facility, 'Bathhouse', 'Hot showers and shared bathrooms.', 14, 2],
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
        $make('guest@campe.test', 'Demo Guest', UserRole::Customer);
    }
}
