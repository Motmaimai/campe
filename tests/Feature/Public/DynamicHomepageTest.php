<?php

declare(strict_types=1);

namespace Tests\Feature\Public;

use App\Enums\Branch\BranchStatus;
use App\Enums\Content\HomepageLayout;
use App\Enums\Content\HomepageMode;
use App\Exceptions\Domain\InvalidAssignment;
use App\Filament\Pages\HomepageSettings;
use App\Models\AccommodationRate;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\HomepageSetting;
use App\Models\User;
use App\Services\Content\HomepageService;
use App\Services\Content\HomepageSettingsService;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Concerns\BuildsCampeFixtures;
use Tests\TestCase;

final class DynamicHomepageTest extends TestCase
{
    use BuildsCampeFixtures;
    use RefreshDatabase;

    private function configure(array $data): void
    {
        app(HomepageSettingsService::class)->update(User::factory()->superAdmin()->create(), $data + ['mode' => HomepageMode::Auto->value]);
    }

    private function layout(): HomepageLayout
    {
        return app(HomepageService::class)->resolve()->layout;
    }

    public function test_no_public_branch_shows_the_empty_state(): void
    {
        $this->branch(['status' => BranchStatus::Inactive]);

        $this->assertSame(HomepageLayout::Empty, $this->layout());
        $this->get('/')->assertOk()->assertSee('Những điểm đến Campe đầu tiên sắp mở cửa')->assertDontSee('Tìm chỗ trống');
    }

    public function test_auto_with_one_public_branch_renders_that_branch_with_booking(): void
    {
        $branch = $this->branch(['name' => 'Campe Rừng Thông']);
        $this->accommodationType($branch);
        $this->branch(['status' => BranchStatus::Inactive]); // not counted

        $this->assertSame(HomepageLayout::Single, $this->layout());
        $this->get('/')->assertOk()
            ->assertSee('Campe Rừng Thông')
            ->assertSee('Chọn ngày ở tại Campe Rừng Thông')
            ->assertSeeLivewire('booking.stay-search')
            ->assertDontSee('Bạn muốn cắm trại ở đâu?'); // no branch/destination picker
    }

    public function test_auto_with_two_public_branches_renders_the_listing(): void
    {
        $this->branch(['name' => 'Campe Một']);
        $this->branch(['name' => 'Campe Hai', 'status' => BranchStatus::TemporarilyClosed]);

        $this->assertSame(HomepageLayout::Multi, $this->layout());
        $this->get('/')->assertOk()->assertSee('Campe Một')->assertSee('Campe Hai')->assertSee('Bạn muốn cắm trại ở đâu?');
    }

    public function test_multi_mode_lists_even_a_single_branch(): void
    {
        $this->branch(['name' => 'Campe Duy Nhất']);
        $this->configure(['mode' => 'multi']);

        $this->assertSame(HomepageLayout::Multi, $this->layout());
        $this->get('/')->assertOk()->assertSee('Campe Duy Nhất')->assertSee('Đặt chỗ');
    }

    public function test_single_mode_shows_the_featured_branch_among_many(): void
    {
        $this->branch(['name' => 'Campe A']);
        $featured = $this->branch(['name' => 'Campe B']);
        $this->accommodationType($featured);
        $this->configure(['mode' => 'single', 'featured_branch_id' => $featured->id]);

        $resolved = app(HomepageService::class)->resolve();
        $this->assertSame(HomepageLayout::Single, $resolved->layout);
        $this->assertTrue($featured->is($resolved->branch));
        $this->get('/')->assertOk()->assertSee('Chọn ngày ở tại Campe B');
    }

    public function test_single_mode_requires_a_public_featured_branch(): void
    {
        $hidden = $this->branch(['status' => BranchStatus::Inactive]);

        foreach ([['mode' => 'single'], ['mode' => 'single', 'featured_branch_id' => $hidden->id]] as $data) {
            try {
                $this->configure($data);
                $this->fail('Should be refused');
            } catch (InvalidAssignment) {
            }
        }
        $this->assertSame(0, HomepageSetting::query()->count());
    }

    public function test_disabled_featured_branch_falls_back_without_error(): void
    {
        $featured = $this->branch();
        $other = $this->branch(['name' => 'Campe Còn Lại']);
        $this->configure(['mode' => 'single', 'featured_branch_id' => $featured->id]);

        $featured->forceFill(['status' => BranchStatus::Inactive])->save();

        $resolved = app(HomepageService::class)->resolve();
        $this->assertSame(HomepageLayout::Single, $resolved->layout);
        $this->assertTrue($other->is($resolved->branch));
        $this->assertTrue($resolved->fellBack);
        $this->get('/')->assertOk()->assertSee('Campe Còn Lại');
    }

    public function test_deleted_featured_branch_falls_back_without_error(): void
    {
        $featured = $this->branch();
        $this->branch();
        $this->branch();
        $this->configure(['mode' => 'single', 'featured_branch_id' => $featured->id]);

        $featured->delete();

        $this->assertNull(HomepageSetting::query()->value('featured_branch_id'));
        $this->assertSame(HomepageLayout::Multi, $this->layout());
        $this->get('/')->assertOk();
    }

    public function test_single_mode_search_uses_the_booking_engine_with_weekday_and_weekend_prices(): void
    {
        $branch = $this->branch();
        $type = $this->accommodationType($branch, units: 1, price: '1000000.00');
        $period = $this->stay(1, 7);
        $nights = $period->eachNight();
        AccommodationRate::factory()->for($type)->create([
            'name' => 'Cuối tuần', 'starts_on' => $nights[0], 'ends_on' => $nights[6], 'nightly_price' => '1250000.00', 'weekdays' => [5, 6], 'priority' => 5,
        ]);

        $query = ['check_in' => $period->checkIn->toDateString(), 'check_out' => $period->checkOut->toDateString(), 'guests' => 2];

        // 5 weekday nights × 1,000,000 + Friday & Saturday × 1,250,000
        $this->get('/?'.http_build_query($query))->assertOk()->assertSee('7.500.000')->assertSee('Đặt ngay')
            ->assertSee(e(route('checkout.stay', ['branch' => $branch, 'type' => $type->id] + $query)), false);
    }

    public function test_single_mode_shows_sold_out_and_invalid_dates(): void
    {
        $branch = $this->branch();
        $type = $this->accommodationType($branch, units: 1);
        $period = $this->stay(5, 2);
        $this->book($type, $period);

        $this->get('/?check_in='.$period->checkIn->toDateString().'&check_out='.$period->checkOut->toDateString())
            ->assertOk()->assertSee('Đã kín chỗ cho ngày này')->assertDontSee('Đặt ngay');

        $past = now('Asia/Ho_Chi_Minh')->subDays(3)->toDateString();
        $this->get('/?check_in='.$past.'&check_out='.now('Asia/Ho_Chi_Minh')->subDay()->toDateString())
            ->assertOk()->assertSee('role="alert"', false)->assertDontSee('Đặt ngay');
    }

    public function test_multi_mode_search_goes_to_the_branch_availability_page(): void
    {
        $a = $this->branch();
        $this->branch();
        $period = $this->stay(10, 2);

        $this->get(route('search', ['destination' => 'b:'.$a->slug, 'check_in' => $period->checkIn->toDateString(), 'check_out' => $period->checkOut->toDateString(), 'guests' => 3]))
            ->assertRedirect(route('branches.rooms', ['branch' => $a, 'check_in' => $period->checkIn->toDateString(), 'check_out' => $period->checkOut->toDateString(), 'guests' => 3]));
    }

    public function test_settings_and_branch_changes_flush_the_cache(): void
    {
        $a = $this->branch();
        $this->assertSame(HomepageLayout::Single, $this->layout());

        $b = $this->branch(); // branch saved → visible-branch cache flushed
        $this->assertSame(HomepageLayout::Multi, $this->layout());

        $this->configure(['mode' => 'single', 'featured_branch_id' => $b->id, 'hero_title' => 'Tiêu đề mới']);
        $this->assertSame('Tiêu đề mới', app(HomepageSettingsService::class)->current()->heroTitle);
        $this->get('/')->assertSee('Tiêu đề mới');

        $this->configure(['mode' => 'multi']);
        $this->assertSame(HomepageLayout::Multi, $this->layout());
        $this->assertTrue(AuditLog::query()->where('action', 'homepage.settings_updated')->exists());
    }

    public function test_only_super_admins_configure_and_unsafe_links_are_refused(): void
    {
        $branch = $this->branch();

        $this->expectException(AuthorizationException::class);
        try {
            $this->configure(['cta_label' => 'Xem', 'cta_url' => 'javascript:alert(1)']);
            $this->fail('Unsafe link accepted');
        } catch (InvalidAssignment) {
        }
        app(HomepageSettingsService::class)->update(User::factory()->branchAdmin($branch)->create(), ['mode' => 'multi']);
    }

    public function test_admin_page_saves_mode_featured_branch_and_sections(): void
    {
        $branch = $this->branch();
        $type = $this->accommodationType($branch);
        $this->branch();
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::actingAs(User::factory()->superAdmin()->create())->test(HomepageSettings::class)
            ->set('data.mode', 'single')
            ->set('data.featured_branch_id', $branch->id)
            ->set('data.featured_accommodation_type_ids', [$type->id])
            ->set('data.single_sections', ['about', 'rooms'])
            ->call('save')
            ->assertHasNoErrors();

        $config = app(HomepageSettingsService::class)->current();
        $this->assertSame(HomepageMode::Single, $config->mode);
        $this->assertSame($branch->id, $config->featuredBranchId);
        $this->assertSame([$type->id], $config->featuredTypeIds);
        $this->assertFalse($config->shows('gallery'));
        $this->assertTrue($config->shows('rooms'));

        $this->actingAs(User::factory()->branchAdmin($branch)->create())->get('/admin/homepage-settings')->assertForbidden();
    }

    public function test_direct_branch_url_and_seo_are_independent_of_the_mode(): void
    {
        $branch = $this->branch(['name' => 'Campe Biển']);
        $this->accommodationType($branch);
        $this->configure(['mode' => 'single', 'featured_branch_id' => $branch->id, 'seo_title' => 'Glamping bên biển', 'seo_description' => 'Mô tả SEO riêng']);

        $home = $this->get('/?check_in=2030-01-01&check_out=2030-01-02');
        $home->assertOk()
            ->assertSee('<title>Glamping bên biển · Campe</title>', false)
            ->assertSee('<meta name="description" content="Mô tả SEO riêng">', false)
            ->assertSee('<link rel="canonical" href="'.url('/').'">', false)
            ->assertSee('"@id":"'.route('branches.show', $branch).'"', false);

        $this->get(route('branches.show', $branch))->assertOk()
            ->assertSee('<link rel="canonical" href="'.route('branches.show', $branch).'">', false);

        $this->configure(['mode' => 'multi']);
        $this->get(route('branches.show', $branch))->assertOk()->assertSee('Campe Biển');
        $this->get('/sitemap.xml')->assertOk()->assertSee(route('branches.show', $branch), false);
    }
}
