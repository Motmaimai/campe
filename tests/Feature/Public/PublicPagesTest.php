<?php

declare(strict_types=1);

namespace Tests\Feature\Public;

use App\Enums\Branch\BranchStatus;
use App\Enums\User\UserRole;
use App\Livewire\Discovery\DestinationExplorer;
use App\Models\Branch;
use App\Models\Province;
use App\Models\User;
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
        $this->get('/destinations')->assertOk()->assertSee('Tìm điểm cắm trại của bạn');

        $lamDong = Province::query()->where('code', '68')->firstOrFail();
        $this->get("/destinations/{$lamDong->slug}")
            ->assertOk()
            ->assertSee('Campe Đà Lạt Pine Hill')
            ->assertDontSee('Campe Sa Pa Cloud Valley')
            ->assertSee('<link rel="canonical" href="'.route('destinations.province', $lamDong).'">', false);
    }

    public function test_province_without_branches_shows_empty_state(): void
    {
        $empty = Province::query()->where('code', '04')->firstOrFail(); // Cao Bằng has no demo branch

        $this->get("/destinations/{$empty->slug}")->assertOk()->assertSee('Chưa có Campe tại Cao Bằng');
    }

    public function test_explorer_search_and_filters(): void
    {
        Livewire::test(DestinationExplorer::class)
            ->set('search', 'Sa Pa')
            ->assertSee('Campe Sa Pa Cloud Valley')
            ->assertDontSee('Campe Phú Quốc Sand Dunes')
            ->set('search', '')
            ->set('kind', 'dome')
            ->assertSee('Campe Đà Lạt Pine Hill')
            ->assertDontSee('Campe Mộc Châu Tea Meadow');
    }

    public function test_branch_page_shows_details_structured_data_and_actions(): void
    {
        $branch = $this->branch();

        $this->get("/branches/{$branch->slug}")
            ->assertOk()
            ->assertSee($branch->name)
            ->assertSee('"@type":"Campground"', false)
            ->assertSee('Explore in 3D')
            ->assertSee('Book a stay')
            ->assertSee('Lều chuông glamping')
            ->assertSee('Cà phê sữa đá');
    }

    public function test_draft_and_inactive_branches_are_not_public(): void
    {
        $branch = $this->branch();
        $branch->forceFill(['status' => BranchStatus::Draft])->save();
        $this->get("/branches/{$branch->slug}")->assertNotFound();
        $this->get("/branches/{$branch->slug}/experience")->assertNotFound();
        $this->get("/branches/{$branch->slug}/menu")->assertNotFound();

        $branch->forceFill(['status' => BranchStatus::Inactive])->save();
        $this->get("/branches/{$branch->slug}")->assertNotFound();
    }

    public function test_experience_page_exposes_only_public_scene_config_and_demo_label(): void
    {
        $branch = $this->branch();

        $response = $this->get("/branches/{$branch->slug}/experience")
            ->assertOk()
            ->assertSee('Demonstration scene')
            ->assertSee('campeExperience', false)
            ->assertSee('Điểm ngắm bình minh');

        $this->assertStringNotContainsString('storage/app', $response->getContent());
    }

    public function test_rooms_menu_policies_sitemap_and_robots(): void
    {
        $branch = $this->branch();

        $this->get("/branches/{$branch->slug}/rooms")->assertOk()->assertSee('Chọn ngày ở của bạn');
        $this->get("/branches/{$branch->slug}/menu")->assertOk()->assertSee('Cold brew cao nguyên');
        $this->get('/policies')->assertOk();
        $this->get('/sitemap.xml')->assertOk()->assertHeader('Content-Type', 'application/xml')->assertSee(route('branches.show', $branch));
        $this->get('/robots.txt')->assertOk()->assertSee('Disallow: /');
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
        $this->get('/account')->assertOk()->assertSee('Hello, Mai');
    }

    public function test_registration_ignores_role_injection(): void
    {
        $this->post('/register', ['name' => 'X', 'email' => 'x@example.com', 'password' => 'Sup3r-secret!', 'password_confirmation' => 'Sup3r-secret!', 'role' => 'super_admin']);

        $this->assertSame(UserRole::Customer, User::query()->where('email', 'x@example.com')->sole()->role);
    }

    public function test_login_is_rate_limited_and_staff_land_in_admin(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['email' => 'super@campe.test', 'password' => 'wrong']);
        }
        $this->post('/login', ['email' => 'super@campe.test', 'password' => 'password'])->assertStatus(429);

        $this->app['cache']->store()->clear();
        $this->post('/login', ['email' => 'staff.dalat@campe.test', 'password' => 'password'])->assertRedirect('/admin');
    }
}
