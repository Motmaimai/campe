<?php

declare(strict_types=1);

namespace Tests\Feature\Public;

use App\Enums\Accommodation\AccommodationStatus;
use App\Enums\Branch\BranchStatus;
use App\Enums\Content\DestinationMode;
use App\Exceptions\Domain\InvalidAssignment;
use App\Filament\Pages\DestinationSettings;
use App\Models\User;
use App\Services\Content\DestinationSettingsService;
use App\Services\Content\HomepageSettingsService;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Concerns\BuildsCampeFixtures;
use Tests\TestCase;

final class DestinationSettingsTest extends TestCase
{
    use BuildsCampeFixtures;
    use RefreshDatabase;

    public function test_auto_switches_with_the_number_of_public_branches(): void
    {
        $this->branch(['status' => BranchStatus::Inactive]);
        $this->get('/diem-den')->assertOk()->assertViewIs('public.destinations-empty');

        $branch = $this->branch();
        $this->accommodationType($branch);
        $this->get('/diem-den')->assertOk()->assertViewIs('public.destinations-single')
            ->assertSee($branch->name)->assertSeeLivewire('booking.stay-search');
        $this->get('/diem-den?stay[]=dome')->assertOk()->assertViewIs('public.destinations');

        $this->branch();
        $this->get('/diem-den')->assertOk()->assertViewIs('public.destinations');
    }

    public function test_admin_can_configure_destinations_independently_of_home(): void
    {
        $actor = User::factory()->superAdmin()->create();
        $this->actingAs($actor);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $featured = $this->branch();
        $this->branch();
        app(HomepageSettingsService::class)->update($actor, ['mode' => 'multi']);
        $this->get(DestinationSettings::getUrl())->assertOk();

        Livewire::test(DestinationSettings::class)
            ->set('data.mode', DestinationMode::Single->value)
            ->set('data.featured_branch_id', $featured->id)
            ->call('save')->assertHasNoErrors();
        $this->get('/diem-den')->assertOk()->assertViewIs('public.destinations-single')
            ->assertViewHas('branch', fn ($branch) => $branch->is($featured));
        $this->get('/')->assertOk()->assertViewIs('public.home');

        Livewire::test(DestinationSettings::class)
            ->set('data.mode', DestinationMode::Empty->value)
            ->call('save')->assertHasNoErrors();
        $this->get('/diem-den')->assertOk()->assertViewIs('public.destinations-empty');
        $this->get(route('destinations.province', $featured->province))->assertOk()->assertViewIs('public.destinations');
        $this->assertDatabaseHas('audit_logs', ['action' => 'destinations.settings_updated', 'user_id' => $actor->id]);
    }

    public function test_unpublished_featured_branch_falls_back_to_auto(): void
    {
        $featured = $this->branch();
        $remaining = $this->branch();
        $service = app(DestinationSettingsService::class);
        $actor = User::factory()->superAdmin()->create();
        $service->update($actor, ['mode' => 'single', 'featured_branch_id' => $featured->id]);

        $featured->forceFill(['status' => BranchStatus::Inactive])->save();
        $this->get('/diem-den')->assertOk()->assertViewIs('public.destinations-single')
            ->assertViewHas('branch', fn ($branch) => $branch->is($remaining));

        $service->update($actor, ['mode' => 'multi']);
        $this->get('/diem-den')->assertOk()->assertViewIs('public.destinations');
    }

    public function test_single_shows_only_the_featured_branch_stays_menu_and_photos(): void
    {
        $featured = $this->branch();
        $other = $this->branch();
        $stay = $this->accommodationType($featured);
        $stay->update([
            'cover_image_path' => 'accommodation/cover.jpg',
            'gallery_image_paths' => ['accommodation/deck.jpg', 'accommodation/bed.jpg'],
        ]);
        $hidden = $this->accommodationType($featured);
        $hidden->update(['status' => AccommodationStatus::Inactive]);
        $otherStay = $this->accommodationType($other);
        $drink = $this->menuProduct($featured)['product'];
        $otherDrink = $this->menuProduct($other)['product'];
        $featured->images()->create(['path' => 'branches/forest.jpg', 'alt_text' => 'Rừng thông Campe']);
        $actor = User::factory()->superAdmin()->create();
        app(DestinationSettingsService::class)->update($actor, ['mode' => 'single', 'featured_branch_id' => $featured->id]);

        foreach (['/diem-den', route('branches.show', $featured)] as $url) {
            $this->get($url)->assertOk()
                ->assertSee($stay->name)
                ->assertSee($drink->name)
                ->assertSee('Xem ảnh (3)')
                ->assertSee('accommodation/cover.jpg')
                ->assertSee('deck.jpg')
                ->assertSee('bed.jpg')
                ->assertSee('Rừng thông Campe')
                ->assertDontSee($hidden->name)
                ->assertDontSee($otherStay->name)
                ->assertDontSee($otherDrink->name);
        }
    }

    public function test_single_rejects_missing_or_non_public_branches(): void
    {
        $hidden = $this->branch(['status' => BranchStatus::Inactive]);
        $actor = User::factory()->superAdmin()->create();
        $service = app(DestinationSettingsService::class);

        foreach ([[], ['featured_branch_id' => $hidden->id]] as $data) {
            try {
                $service->update($actor, ['mode' => 'single'] + $data);
                $this->fail('Expected invalid featured branch to be rejected.');
            } catch (InvalidAssignment) {
                $this->assertSame(DestinationMode::Auto, $service->current()->mode);
            }
        }
    }

    public function test_branch_admin_cannot_access_or_change_platform_destination_settings(): void
    {
        $branchAdmin = User::factory()->branchAdmin($this->branch())->create();
        $otherBranch = $this->branch();
        $this->actingAs($branchAdmin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->get(DestinationSettings::getUrl())->assertForbidden();

        $this->expectException(AuthorizationException::class);
        app(DestinationSettingsService::class)->update($branchAdmin, ['mode' => 'single', 'featured_branch_id' => $otherBranch->id]);
    }
}
