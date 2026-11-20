<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Enums\Payment\PaymentMethod;
use App\Models\AccommodationType;
use App\Models\Branch;
use App\Models\BranchScene;
use App\Models\HeroBanner;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsCampeFixtures;
use Tests\TestCase;

/** Renders every admin page against demo data for each role, catching wiring/regression errors. */
final class AdminPagesRenderTest extends TestCase
{
    use BuildsCampeFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    /** @return list<string> */
    private function pages(): array
    {
        $branch = Branch::query()->where('slug', 'campe-da-lat-pine-hill')->firstOrFail();
        $type = AccommodationType::query()->where('branch_id', $branch->id)->firstOrFail();
        $reservation = $this->book($type, $this->stay(3, 2), method: PaymentMethod::BankTransfer);
        $order = Order::factory()->create(['branch_id' => $branch->id]);
        $product = Product::query()->whereNull('branch_id')->firstOrFail();
        $scene = BranchScene::query()->where('branch_id', $branch->id)->firstOrFail();
        app(AuditLogger::class)->log('test.event', $branch, ['x' => 1]);

        return [
            '/admin',
            '/admin/branches', '/admin/branches/create', "/admin/branches/{$branch->slug}/edit",
            '/admin/accommodation-types', '/admin/accommodation-types/create', "/admin/accommodation-types/{$type->id}/edit",
            '/admin/reservations', "/admin/reservations/{$reservation->code}",
            '/admin/orders', "/admin/orders/{$order->code}",
            '/admin/payments',
            '/admin/products', '/admin/products/create', "/admin/products/{$product->id}/edit",
            '/admin/branch-menu-items',
            '/admin/branch-scenes', "/admin/branch-scenes/{$scene->id}/edit",
            '/admin/reviews',
            '/admin/users', '/admin/users/create',
            '/admin/provinces', '/admin/amenities', '/admin/menu-categories', '/admin/audit-logs',
            '/admin/hero-banners', '/admin/hero-banners/create', '/admin/hero-banners/'.HeroBanner::query()->value('id').'/edit',
            '/admin/reports', '/admin/homepage-settings',
        ];
    }

    public function test_super_admin_can_render_every_page(): void
    {
        $this->actingAs(User::query()->where('email', 'super@campe.test')->sole());

        foreach ($this->pages() as $url) {
            $this->get($url)->assertOk();
        }
    }

    public function test_branch_admin_pages_render_or_are_forbidden_but_never_error(): void
    {
        $this->actingAs(User::query()->where('email', 'admin.dalat@campe.test')->sole());

        foreach ($this->pages() as $url) {
            $status = $this->get($url)->getStatusCode();
            $this->assertContains($status, [200, 403], "{$url} returned {$status}");
        }
    }

    public function test_staff_pages_render_or_are_forbidden_but_never_error(): void
    {
        $this->actingAs(User::query()->where('email', 'staff.dalat@campe.test')->sole());

        foreach ($this->pages() as $url) {
            $status = $this->get($url)->getStatusCode();
            $this->assertContains($status, [200, 403], "{$url} returned {$status}");
        }
    }
}
