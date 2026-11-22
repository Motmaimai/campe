<?php

declare(strict_types=1);

namespace Tests\Feature\Public;

use App\Models\Branch;
use App\Services\Content\HomepageService;
use Database\Seeders\HaiHoaBranchSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

final class HaiHoaBranchSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_hai_hoa_is_the_only_seeded_branch_and_its_public_preview_uses_pa05(): void
    {
        Storage::fake('public');
        $this->seed(HaiHoaBranchSeeder::class);
        $branch = Branch::query()->sole();
        $scene = $branch->scene()->sole();
        $type = $branch->accommodationTypes()->sole();

        $this->assertSame('Thanh Hóa', $branch->province->name);
        $this->assertSame('https://maps.app.goo.gl/65YRtRdxKR9YN9Rb9', $branch->directionsUrl());
        $this->assertNull($branch->latitude);
        $this->assertFalse($branch->isBookable());
        $this->assertFalse($branch->isOrderable());
        $this->assertTrue($scene->is_demonstration);
        $this->assertSame(['B1', 'B2', 'B3', 'B4'], $type->units()->pluck('code')->all());
        $this->assertSame($branch->id, app(HomepageService::class)->resolve()->branch?->id);
        $this->assertSame(4, $scene->hotspots()->whereNotNull('accommodation_unit_id')->count());
        $this->assertSame(3, $branch->menuItems()->count());
        Storage::disk('public')->assertExists([$branch->cover_image_path, $scene->model_path, $type->cover_image_path]);
        $this->assertSame('glTF', substr(Storage::disk('public')->get($scene->model_path), 0, 4));

        $this->get(route('branches.show', $branch))->assertOk()->assertSee($branch->directionsUrl());
        $this->get(route('branches.experience', $branch))->assertOk()->assertSee('campe-hai-hoa-pa05.glb');

        $branch->update(['tagline' => 'Campe Hải Hòa chuẩn bị khai trương']);
        $this->seed(HaiHoaBranchSeeder::class);
        $this->assertSame('Campe Hải Hòa chuẩn bị khai trương', $branch->refresh()->tagline);
        $this->assertSame(9, $scene->hotspots()->count());
        $this->assertSame(1, Branch::query()->count());
    }

    public function test_mock_prices_are_never_seeded_in_production(): void
    {
        app()->detectEnvironment(fn () => 'production');

        $this->expectException(RuntimeException::class);
        app(HaiHoaBranchSeeder::class)->run();
    }
}
