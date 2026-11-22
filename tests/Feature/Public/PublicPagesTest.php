<?php

declare(strict_types=1);

namespace Tests\Feature\Public;

use App\Data\BranchSearchCriteria;
use App\Enums\Branch\BranchStatus;
use App\Enums\User\UserRole;
use App\Livewire\Discovery\DestinationExplorer;
use App\Models\Branch;
use App\Models\Province;
use App\Models\User;
use App\Services\Branch\BranchService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

final class PublicPagesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    private function branch(): Branch
    {
        return Branch::query()->where('slug', 'campe-da-lat-pine-hill')->firstOrFail();
    }

    public function test_homepage_renders_brand_and_live_destinations(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('<html lang="vi"', false)
            ->assertSee('Tìm chỗ trống')
            ->assertSee('Campe Đà Lạt Pine Hill')
            ->assertSee('Lâm Đồng')
            ->assertSee('Săn mây Đà Lạt, ngủ giữa rừng thông') // admin-managed banner
            ->assertSee('Lều glamping') // translated stay type shortcut
            ->assertDontSee('Khách đã ở nói gì'); // no reviews exist: section hidden, nothing fabricated
    }

    public function test_destinations_pages_and_province_filter(): void
    {
        $this->get('/diem-den')->assertOk()->assertSee('Tìm điểm cắm trại của bạn');

        $lamDong = Province::query()->where('code', '68')->firstOrFail();
        $this->get("/diem-den/{$lamDong->slug}")
            ->assertOk()
            ->assertSee('Campe Đà Lạt Pine Hill')
            ->assertDontSee('Campe Sa Pa Cloud Valley')
            ->assertSee('<link rel="canonical" href="'.route('destinations.province', $lamDong).'">', false);
    }

    public function test_province_without_branches_shows_empty_state(): void
    {
        $empty = Province::query()->where('code', '04')->firstOrFail(); // Cao Bằng has no demo branch

        $this->get("/diem-den/{$empty->slug}")->assertOk()->assertSee('Chưa có Campe tại Cao Bằng');
    }

    public function test_explorer_search_and_filters(): void
    {
        Livewire::test(DestinationExplorer::class)
            ->set('search', 'Sa Pa')
            ->assertSee('Campe Sa Pa Cloud Valley')
            ->assertDontSee('Campe Phú Quốc Sand Dunes')
            ->set('search', '')
            ->call('toggleKind', 'dome')
            ->assertSee('Campe Đà Lạt Pine Hill')
            ->assertSee('Campe Phú Quốc Sand Dunes')
            ->assertDontSee('Campe Mộc Châu Tea Meadow')
            ->call('toggleKind', 'tent_pitch') // several types = any of them
            ->assertSee('Campe Mộc Châu Tea Meadow')
            ->assertSee('Nhà vòm') // active filter chip
            ->call('clearFilters')
            ->assertSet('kinds', []);
    }

    public function test_homepage_stay_links_with_a_single_value_still_work(): void
    {
        $this->get('/diem-den?stay=dome')
            ->assertOk()
            ->assertSee('Campe Đà Lạt Pine Hill')
            ->assertDontSee('Campe Mộc Châu Tea Meadow');
    }

    public function test_price_band_and_sorting(): void
    {
        $component = Livewire::test(DestinationExplorer::class)
            ->call('setPrice', 'under_500k') // only the tent-pitch branches have a stay under 500.000 ₫
            ->assertSee('Campe Sa Pa Cloud Valley')
            ->assertSee('Campe Mộc Châu Tea Meadow')
            ->assertDontSee('Campe Phú Quốc Sand Dunes')
            ->call('setPrice', 'under_500k') // clicking again clears it
            ->assertSet('priceBand', '')
            ->set('sort', 'price_desc');

        // Highest starting price first: Ba Vì (1.650.000) before Sa Pa (250.000).
        // (Compare rendered HTML: Livewire's assertSeeInOrder reads JSON with escaped diacritics.)
        $this->assertBefore('Campe Ba Vì Forest Garden', 'Campe Sa Pa Cloud Valley', $component->html());

        $this->assertBefore('Campe Sa Pa Cloud Valley', 'Campe Ba Vì Forest Garden', $component->set('sort', 'price_asc')->html());
        $component->set('sort', 'not-a-sort')->assertSet('sort', 'recommended');
    }

    private function assertBefore(string $first, string $second, string $html): void
    {
        $a = mb_strpos($html, $first);
        $b = mb_strpos($html, $second);
        $this->assertNotFalse($a, "{$first} not rendered");
        $this->assertNotFalse($b, "{$second} not rendered");
        $this->assertLessThan($b, $a, "{$first} should appear before {$second}");
    }

    public function test_facet_counts_reflect_the_province_scope(): void
    {
        $service = app(BranchService::class);
        $lamDong = Province::query()->where('code', '68')->firstOrFail();

        $all = $service->facets(new BranchSearchCriteria);
        $scoped = $service->facets(new BranchSearchCriteria(provinceId: $lamDong->id));

        $this->assertSame(5, $all['total']);
        $this->assertSame(2, $all['kinds']['dome']);
        $this->assertSame(1, $scoped['total']);
        $this->assertSame(1, $scoped['kinds']['dome']);
        $this->assertSame(0, $scoped['kinds']['tent_pitch']);
    }

    public function test_dates_are_carried_into_availability_links(): void
    {
        $in = now('Asia/Ho_Chi_Minh')->addDays(10)->toDateString();
        $out = now('Asia/Ho_Chi_Minh')->addDays(12)->toDateString();

        Livewire::test(DestinationExplorer::class)
            ->set('checkIn', $in)
            ->set('checkOut', $out)
            ->assertSee('Xem chỗ trống')
            ->assertSee(e(route('branches.rooms', ['branch' => 'campe-da-lat-pine-hill', 'check_in' => $in, 'check_out' => $out, 'guests' => 2])), false)
            ->set('checkOut', $in) // inverted dates are ignored
            ->assertDontSee('Xem chỗ trống');
    }

    public function test_branch_page_shows_details_structured_data_and_actions(): void
    {
        $branch = $this->branch();

        $this->get("/co-so/{$branch->slug}")
            ->assertOk()
            ->assertSee($branch->name)
            ->assertSee('"@type":"Campground"', false)
            ->assertSee('Khám phá 3D')
            ->assertSee('Đặt chỗ nghỉ')
            ->assertSee('Lều chuông glamping')
            ->assertSee('Cà phê sữa đá');
    }

    public function test_branch_page_leads_with_a_booking_panel_and_a_printed_style_menu(): void
    {
        $branch = $this->branch();
        $from = $branch->accommodationTypes()->min('base_price');

        $html = $this->get("/co-so/{$branch->slug}")->assertOk()
            ->assertSee('id="dat-cho"', false)
            ->assertSee('action="'.route('branches.rooms', $branch).'"', false) // dates + guests go straight to availability
            ->assertSee('Xem chỗ trống &amp; giá', false)
            ->assertSee(format_money($from))                               // "from" price is the cheapest active stay
            ->assertSee(e(route('branches.rooms', ['branch' => $branch, 'stay' => 'glamping_tent'])), false)
            ->assertSee('35k')                                              // menu prices in printed-menu form
            ->getContent();

        // The booking panel comes before the rest of the page content.
        $this->assertLessThan(strpos($html, 'id="overview"'), strpos($html, 'id="dat-cho"'));
    }

    public function test_draft_and_inactive_branches_are_not_public(): void
    {
        $branch = $this->branch();
        $branch->forceFill(['status' => BranchStatus::Draft])->save();
        $this->get("/co-so/{$branch->slug}")->assertNotFound();
        $this->get("/co-so/{$branch->slug}/trai-nghiem")->assertNotFound();
        $this->get("/co-so/{$branch->slug}/thuc-don")->assertNotFound();

        $branch->forceFill(['status' => BranchStatus::Inactive])->save();
        $this->get("/co-so/{$branch->slug}")->assertNotFound();
    }

    public function test_experience_page_exposes_only_public_scene_config_and_demo_label(): void
    {
        $branch = $this->branch();

        $response = $this->get("/co-so/{$branch->slug}/trai-nghiem")
            ->assertOk()
            ->assertSee('Demonstration scene')
            ->assertSee('campeExperience', false)
            ->assertSee('Điểm ngắm bình minh');

        $this->assertStringNotContainsString('storage/app', $response->getContent());
    }

    public function test_rooms_menu_policies_sitemap_and_robots(): void
    {
        $branch = $this->branch();

        $type = $branch->accommodationTypes()->active()->firstOrFail();
        $this->get("/co-so/{$branch->slug}/luu-tru")->assertOk()
            ->assertSee('Các hạng chỗ nghỉ')
            ->assertSee($type->name)
            ->assertSee('Giá tham khảo / đêm')
            ->assertDontSee(route('checkout.stay', $branch));
        $this->get("/co-so/{$branch->slug}/thuc-don")->assertOk()->assertSee('Cold brew cao nguyên');
        $this->get('/chinh-sach')->assertOk();
        $this->get('/sitemap.xml')->assertOk()->assertHeader('Content-Type', 'application/xml')->assertSee(route('branches.show', $branch));
        $this->get('/robots.txt')->assertOk()->assertSee('Disallow: /');
    }

    public function test_legacy_public_urls_redirect_to_canonicals_in_one_step(): void
    {
        $branch = $this->branch();
        $this->get("/branches/{$branch->slug}/rooms?guests=3")
            ->assertStatus(301)->assertRedirect(route('branches.rooms', ['branch' => $branch, 'guests' => 3]));
        $this->get("/branches/{$branch->slug}")
            ->assertStatus(301)->assertRedirect(route('branches.show', $branch));
        $this->get('/destinations/lam-dong')->assertStatus(301)->assertRedirect(route('destinations.province', 'lam-dong'));
        $this->get('/policies')->assertStatus(301)->assertRedirect(route('policies'));
    }

    public function test_accommodation_metadata_is_scoped_and_noindex_branch_is_excluded_from_sitemap(): void
    {
        app()->detectEnvironment(fn () => 'production');
        $branch = $this->branch();
        $type = $branch->accommodationTypes()->active()->firstOrFail();
        $url = route('branches.accommodation', ['branch' => $branch, 'stay' => $type->slug]);
        $this->get($url)->assertOk()
            ->assertSee('<link rel="canonical" href="'.$url.'">', false)
            ->assertSee('name="robots" content="index, follow"', false)
            ->assertSee('"@type":"Accommodation"', false)
            ->assertSee('"@type":"BreadcrumbList"', false);
        $this->get(route('branches.accommodation', ['branch' => 'campe-sa-pa-cloud-valley', 'stay' => $type->slug]))
            ->assertNotFound();
        $this->get('/sitemap.xml')->assertOk()->assertSee($url)->assertDontSee('/branches/');
        $this->get('/robots.txt')->assertOk()->assertSee('Sitemap: '.route('sitemap'))->assertSee('Disallow: /staff');
        $this->get(route('branches.rooms', ['branch' => $branch, 'guests' => 2]))->assertOk()
            ->assertSee('name="robots" content="noindex, follow"', false);

        $branch->forceFill(['seo_noindex' => true, 'seo_title' => 'Campe Pine Hill · Tiêu đề tùy chỉnh'])->save();
        $this->get(route('branches.show', $branch))->assertOk()
            ->assertSee('Campe Pine Hill · Tiêu đề tùy chỉnh')->assertSee('name="robots" content="noindex, nofollow"', false);
        $this->get('/sitemap.xml')->assertOk()->assertDontSee($url)->assertDontSee(route('branches.show', $branch));
    }

    public function test_customer_area_requires_login_and_auth_pages_work(): void
    {
        $this->get('/account')->assertRedirect('/login');
        $this->get('/login')->assertOk();
        $this->get('/register')->assertOk();

        $this->post('/register', ['name' => 'Mai', 'email' => 'mai@example.com', 'password' => 'Sup3r-secret!', 'password_confirmation' => 'Sup3r-secret!'])
            ->assertRedirect(route('account'));

        $user = User::query()->where('email', 'mai@example.com')->sole();
        $this->assertSame(UserRole::Customer, $user->role);
        $this->get('/account')->assertOk()->assertSee('Xin chào, Mai');
    }

    public function test_registration_ignores_role_injection(): void
    {
        $this->post('/register', ['name' => 'X', 'email' => 'x@example.com', 'password' => 'Sup3r-secret!', 'password_confirmation' => 'Sup3r-secret!', 'role' => 'super_admin']);

        $this->assertSame(UserRole::Customer, User::query()->where('email', 'x@example.com')->sole()->role);
    }

    public function test_login_is_rate_limited_and_each_role_lands_in_its_area(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['email' => 'super@campe.test', 'password' => 'wrong']);
        }
        $this->post('/login', ['email' => 'super@campe.test', 'password' => 'password'])->assertStatus(429);

        $this->app['cache']->store()->clear();
        $this->post('/login', ['email' => 'staff.dalat@campe.test', 'password' => 'password'])->assertRedirect(route('staff.dashboard'));
        $this->post('/logout');
        $this->post('/login', ['email' => 'admin.dalat@campe.test', 'password' => 'password'])->assertRedirect('/admin');
    }
}
