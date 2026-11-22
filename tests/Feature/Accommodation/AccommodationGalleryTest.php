<?php

declare(strict_types=1);

namespace Tests\Feature\Accommodation;

use App\Filament\Resources\AccommodationTypes\AccommodationTypeResource;
use App\Filament\Resources\AccommodationTypes\Pages\EditAccommodationType;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Concerns\BuildsCampeFixtures;
use Tests\TestCase;

final class AccommodationGalleryTest extends TestCase
{
    use BuildsCampeFixtures;
    use RefreshDatabase;

    public function test_branch_admin_can_upload_multiple_ordered_photos_to_own_accommodation(): void
    {
        Storage::fake('public');
        $branch = $this->branch();
        $stay = $this->accommodationType($branch);
        $this->actingAs(User::factory()->branchAdmin($branch)->create());
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::test(EditAccommodationType::class, ['record' => $stay->getRouteKey()])
            ->set('data.gallery_image_paths', [
                UploadedFile::fake()->image('deck.jpg', 320, 240),
                UploadedFile::fake()->image('bed.jpg', 640, 480),
            ])
            ->call('save')
            ->assertHasNoErrors();

        $paths = $stay->refresh()->gallery_image_paths;
        $this->assertCount(2, $paths);
        Storage::disk('public')->assertExists($paths);
        $this->assertSame([320, 640], array_map(
            fn (string $path): int => getimagesize(Storage::disk('public')->path($path))[0],
            $paths,
        ));
    }

    public function test_branch_admin_cannot_attach_another_branchs_photo_or_edit_its_gallery(): void
    {
        Storage::fake('public');
        $branch = $this->branch();
        $stay = $this->accommodationType($branch);
        $other = $this->accommodationType();
        $other->update(['gallery_image_paths' => ['accommodation/other.jpg']]);
        Storage::disk('public')->put('accommodation/other.jpg', 'other branch photo');
        $this->actingAs(User::factory()->branchAdmin($branch)->create());
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $this->get(AccommodationTypeResource::getUrl('edit', ['record' => $other]))->assertNotFound();
        Livewire::test(EditAccommodationType::class, ['record' => $stay->getRouteKey()])
            ->set('data.gallery_image_paths', ['accommodation/other.jpg'])
            ->call('save')
            ->assertHasErrors();
        $this->assertNull($stay->refresh()->gallery_image_paths);
    }
}
