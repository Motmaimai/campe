<?php

declare(strict_types=1);

namespace Tests\Feature\Public;

use App\Enums\Branch\BranchStatus;
use App\Exceptions\Domain\InvalidAssignment;
use App\Filament\Resources\HeroBanners\Pages\CreateHeroBanner;
use App\Models\AuditLog;
use App\Models\HeroBanner;
use App\Models\User;
use App\Services\Branch\BranchService;
use App\Services\Content\HeroBannerService;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BuildsCampeFixtures;
use Tests\TestCase;

final class HomeSearchAndBannersTest extends TestCase
{
    use BuildsCampeFixtures;
    use RefreshDatabase;

    public function test_only_live_banners_show_in_order(): void
    {
        $this->branch();
        $this->branch(); // banners belong to the multi-branch homepage
        HeroBanner::factory()->create(['title' => 'Thứ hai', 'sort_order' => 2]);
        HeroBanner::factory()->create(['title' => 'Thứ nhất', 'sort_order' => 1]);
        HeroBanner::factory()->create(['title' => 'Đang ẩn', 'is_active' => false]);
        HeroBanner::factory()->create(['title' => 'Chưa tới lịch', 'starts_at' => now()->addDay()]);
        HeroBanner::factory()->create(['title' => 'Đã hết hạn', 'ends_at' => now()->subMinute()]);

        $this->assertSame(['Thứ nhất', 'Thứ hai'], app(HeroBannerService::class)->liveBanners()->pluck('title')->all());

        $this->get('/')->assertOk()->assertSeeInOrder(['Thứ nhất', 'Thứ hai'])->assertDontSee('Đang ẩn')->assertDontSee('Đã hết hạn');
    }

    public function test_homepage_falls_back_to_illustrated_slide_without_banners(): void
    {
        $this->branch();
        $this->branch();
        $this->get('/')->assertOk()->assertSee('Thức dậy giữa rừng thông. Pha chậm buổi sáng.');
    }

    /** @return array<string, array{?string, bool}> */
    public static function links(): array
    {
        return [
            'empty' => [null, true],
            'site path' => ['/diem-den/lam-dong', true],
            'https' => ['https://campe.example/uu-dai', true],
            'javascript' => ['javascript:alert(1)', false],
            'protocol-relative' => ['//evil.example', false],
            'backslash trick' => ['/\\evil.example', false],
            'plain http' => ['http://campe.example', false],
            'data uri' => ['data:text/html,hi', false],
        ];
    }

    #[DataProvider('links')]
    public function test_banner_links_must_be_safe(?string $url, bool $safe): void
    {
        $this->assertSame($safe, HeroBannerService::isSafeLink($url));
    }

    public function test_service_rejects_unsafe_links_and_non_super_admins(): void
    {
        $super = User::factory()->superAdmin()->create();
        $service = app(HeroBannerService::class);
        $data = ['title' => 'X', 'image_path' => 'banners/x.jpg', 'image_alt' => 'x'];

        try {
            $service->create($super, [...$data, 'cta_label' => 'Go', 'cta_url' => 'javascript:alert(1)']);
            $this->fail('Unsafe link accepted.');
        } catch (InvalidAssignment) {
        }

        $this->expectException(AuthorizationException::class);
        $service->create(User::factory()->branchAdmin()->create(), $data);
    }

    public function test_only_super_admin_reaches_banner_admin(): void
    {
        $branch = $this->branch();

        $this->actingAs(User::factory()->superAdmin()->create())->get('/admin/hero-banners')->assertOk();
        $this->actingAs(User::factory()->branchAdmin($branch)->create())->get('/admin/hero-banners')->assertForbidden();
        $this->actingAs(User::factory()->staff($branch)->create())->get('/admin/hero-banners/create')->assertForbidden();
    }

    public function test_super_admin_creates_banner_through_filament_and_it_is_audited(): void
    {
        Storage::fake('public');
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($super = User::factory()->superAdmin()->create());

        Livewire::test(CreateHeroBanner::class)
            ->fillForm([
                'image_path' => UploadedFile::fake()->image('banner.jpg', 2400, 1000),
                'image_alt' => 'Lều trong rừng thông',
                'title' => 'Mùa thu ở Đà Lạt',
                'cta_label' => 'Xem ngay',
                'cta_url' => 'javascript:alert(1)',
                'is_active' => true,
            ])
            ->call('create')
            ->assertHasFormErrors(['cta_url']);

        Livewire::test(CreateHeroBanner::class)
            ->fillForm([
                'image_path' => UploadedFile::fake()->image('banner.jpg', 2400, 1000),
                'image_alt' => 'Lều trong rừng thông',
                'title' => 'Mùa thu ở Đà Lạt',
                'cta_label' => 'Xem ngay',
                'cta_url' => '/diem-den',
                'is_active' => true,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $banner = HeroBanner::query()->sole();
        $this->assertSame($super->id, $banner->created_by);
        Storage::disk('public')->assertExists($banner->image_path);
        $this->assertTrue(AuditLog::query()->where('action', 'banner.created')->exists());
    }

    public function test_deleting_a_banner_removes_its_image(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('banners/old.jpg', 'x');
        $banner = HeroBanner::factory()->create(['image_path' => 'banners/old.jpg']);

        app(HeroBannerService::class)->delete(User::factory()->superAdmin()->create(), $banner);

        $this->assertModelMissing($banner);
        Storage::disk('public')->assertMissing('banners/old.jpg');
    }

    public function test_search_redirects_to_branch_availability_with_dates(): void
    {
        $branch = $this->branch();

        $this->get('/tim-kiem?'.http_build_query(['destination' => 'b:'.$branch->slug, 'check_in' => '2026-12-01', 'check_out' => '2026-12-03', 'guests' => 3]))
            ->assertRedirect(route('branches.rooms', ['branch' => $branch, 'check_in' => '2026-12-01', 'check_out' => '2026-12-03', 'guests' => 3]));
    }

    public function test_search_redirects_to_province_and_repairs_inverted_dates(): void
    {
        $branch = $this->branch();
        $province = $branch->province;

        $this->get('/tim-kiem?'.http_build_query(['destination' => 'p:'.$province->slug, 'check_in' => '2026-12-05', 'check_out' => '2026-12-01']))
            ->assertRedirect(route('destinations.province', ['province' => $province, 'check_in' => '2026-12-05', 'check_out' => '2026-12-06']));
    }

    public function test_search_ignores_hidden_branches_and_rejects_garbage(): void
    {
        $draft = $this->branch(['status' => BranchStatus::Draft]);

        $this->get('/tim-kiem?destination=b:'.$draft->slug)->assertRedirect(route('destinations.index'));
        $this->get('/tim-kiem?destination='.urlencode('x:<script>'))->assertSessionHasErrors('destination');
        $this->get('/tim-kiem?guests=500')->assertSessionHasErrors('guests');
    }

    public function test_destination_dropdown_lists_provinces_and_public_branches_only(): void
    {
        $public = $this->branch(['name' => 'Campe Công Khai']);
        $this->branch(['name' => 'Campe Nháp', 'status' => BranchStatus::Draft]);

        $labels = array_column(app(BranchService::class)->destinationOptions(), 'label');

        $this->assertContains('Campe Công Khai', $labels);
        $this->assertContains($public->province->name, $labels);
        $this->assertNotContains('Campe Nháp', $labels);
    }

    public function test_admin_and_public_site_are_vietnamese(): void
    {
        $this->actingAs(User::factory()->superAdmin()->create());

        $this->get('/admin')->assertOk()->assertSee('<html', false)->assertSee('lang="vi"', false);
        $this->get('/')->assertSee('lang="vi"', false);
    }
}
