<?php

declare(strict_types=1);

namespace Tests\Feature\Authorization;

use App\Enums\Order\OrderStatus;
use App\Enums\User\UserRole;
use App\Exceptions\Domain\InvalidAssignment;
use App\Filament\Resources\AccommodationTypes\Pages\CreateAccommodationType;
use App\Filament\Resources\Branches\Pages\ListBranches;
use App\Filament\Resources\Orders\Pages\ListOrders;
use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Models\AccommodationType;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Order;
use App\Models\User;
use App\Services\Branch\BranchService;
use App\Services\Staff\BranchStaffService;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BuildsCampeFixtures;
use Tests\TestCase;

final class AdminAccessTest extends TestCase
{
    use BuildsCampeFixtures;
    use RefreshDatabase;

    private Branch $branchA;

    private Branch $branchB;

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->branchA = $this->branch(['name' => 'Campe Alpha']);
        $this->branchB = $this->branch(['name' => 'Campe Bravo']);
    }

    public function test_customers_inactive_and_unassigned_staff_cannot_enter_the_panel(): void
    {
        $this->actingAs(User::factory()->create())->get('/admin')->assertForbidden();
        $this->actingAs(User::factory()->staff($this->branchA)->inactive()->create())->get('/admin')->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => UserRole::BranchStaff]))->get('/admin')->assertForbidden();
    }

    public function test_each_role_reaches_its_dashboard(): void
    {
        $this->actingAs(User::factory()->superAdmin()->create())->get('/admin')->assertOk()->assertSee('Tổng quan hệ thống Campe');
        $this->actingAs(User::factory()->branchAdmin($this->branchA)->create())->get('/admin')->assertOk()->assertSee('Campe Alpha');
        // Branch staff work in the Staff Operations Portal, never in Filament.
        $this->actingAs(User::factory()->staff($this->branchA)->create())->get('/admin')->assertForbidden();
    }

    public function test_admin_sidebar_groups_related_modules_and_marks_the_current_group(): void
    {
        $this->actingAs(User::factory()->superAdmin()->create())->get('/admin/menu-categories')
            ->assertOk()
            ->assertSee('data-default-group="Vận hành hằng ngày"', false)
            ->assertSeeInOrder(['Vận hành hằng ngày', 'Chi nhánh &amp; chỗ ở', 'Thực đơn &amp; kho', 'Tài chính &amp; báo cáo', 'Email &amp; thông báo', 'Website &amp; hệ thống'], false)
            ->assertSee('fi-sidebar-group fi-active fi-collapsible', false);
    }

    public function test_branch_admin_sidebar_hides_global_resources(): void
    {
        $this->actingAs(User::factory()->branchAdmin($this->branchA)->create())->get('/admin/orders')
            ->assertOk()
            ->assertDontSee('href="'.route('filament.admin.resources.menu-categories.index').'"', false)
            ->assertDontSee('href="'.route('filament.admin.resources.audit-logs.index').'"', false);
    }

    /** @return array<string, array{string, int}> */
    public static function staffForbiddenPages(): array
    {
        return [
            'branches' => ['/admin/branches', 403],
            'accommodation' => ['/admin/accommodation-types', 403],
            'payments' => ['/admin/payments', 403],
            'products' => ['/admin/products', 403],
            'users' => ['/admin/users', 403],
            'audit log' => ['/admin/audit-logs', 403],
            'provinces' => ['/admin/provinces', 403],
        ];
    }

    #[DataProvider('staffForbiddenPages')]
    public function test_staff_cannot_open_administrative_pages(string $url, int $status): void
    {
        $this->actingAs(User::factory()->staff($this->branchA)->create())->get($url)->assertStatus($status);
    }

    public function test_staff_cannot_open_even_operational_admin_pages(): void
    {
        $staff = User::factory()->staff($this->branchA)->create();

        $this->actingAs($staff)->get('/admin/orders')->assertForbidden();
        $this->actingAs($staff)->get('/admin/reservations')->assertForbidden();
    }

    public function test_branch_admin_cannot_open_global_pages(): void
    {
        $admin = User::factory()->branchAdmin($this->branchA)->create();

        $this->actingAs($admin)->get('/admin/branches/create')->assertForbidden();
        $this->actingAs($admin)->get('/admin/audit-logs')->assertForbidden();
        $this->actingAs($admin)->get('/admin/provinces')->assertForbidden();
        $this->actingAs($admin)->get('/admin/menu-categories')->assertForbidden();
    }

    public function test_branch_admin_sees_only_their_branch_and_gets_404_for_others(): void
    {
        $admin = User::factory()->branchAdmin($this->branchA)->create();
        $this->actingAs($admin);

        Livewire::test(ListBranches::class)
            ->assertCanSeeTableRecords([$this->branchA])
            ->assertCanNotSeeTableRecords([$this->branchB]);

        $this->get("/admin/branches/{$this->branchA->slug}/edit")->assertOk();
        $this->get("/admin/branches/{$this->branchB->slug}/edit")->assertNotFound();
        $this->get('/admin/branches/'.$this->branchB->getKey().'/edit')->assertNotFound();
    }

    public function test_url_tampering_on_operational_records_returns_404(): void
    {
        $staffA = User::factory()->branchAdmin($this->branchA)->create();
        $orderB = Order::factory()->create(['branch_id' => $this->branchB->id]);
        $reservationB = $this->book($this->accommodationType($this->branchB), $this->stay(5, 1));

        $this->actingAs($staffA)->get("/admin/orders/{$orderB->getRouteKey()}")->assertNotFound();
        $this->actingAs($staffA)->get("/admin/orders/{$orderB->getKey()}")->assertNotFound();
        $this->actingAs($staffA)->get("/admin/reservations/{$reservationB->getRouteKey()}")->assertNotFound();
    }

    public function test_forged_livewire_action_on_another_branch_order_is_rejected(): void
    {
        $staffA = User::factory()->branchAdmin($this->branchA)->create();
        $orderA = Order::factory()->create(['branch_id' => $this->branchA->id]);
        $orderB = Order::factory()->create(['branch_id' => $this->branchB->id]);
        $this->actingAs($staffA);

        Livewire::test(ListOrders::class)
            ->assertCanSeeTableRecords([$orderA])
            ->assertCanNotSeeTableRecords([$orderB])
            ->callTableAction('advance', $orderA);

        $this->assertSame(OrderStatus::Confirmed, $orderA->fresh()->status);

        try {
            Livewire::test(ListOrders::class)->callTableAction('advance', $orderB);
        } catch (\Throwable) {
            // Filament may throw when the record is outside the table query; either way nothing changes.
        }

        $this->assertSame(OrderStatus::Pending, $orderB->fresh()->status);
    }

    public function test_branch_admin_cannot_create_accommodation_for_another_branch_by_forging_branch_id(): void
    {
        $admin = User::factory()->branchAdmin($this->branchA)->create();
        $this->actingAs($admin);

        try {
            Livewire::test(CreateAccommodationType::class)
                ->fillForm([
                    'branch_id' => $this->branchB->id,
                    'name' => 'Forged cabin', 'kind' => 'cabin', 'status' => 'active', 'max_guests' => 2, 'base_price' => 100000,
                ])
                ->call('create');
        } catch (AuthorizationException) {
        }

        $this->assertFalse(AccommodationType::query()->where('branch_id', $this->branchB->id)->exists());
    }

    public function test_branch_admin_creates_staff_only_in_their_branch_and_cannot_escalate(): void
    {
        $admin = User::factory()->branchAdmin($this->branchA)->create();
        $this->actingAs($admin);

        Livewire::test(CreateUser::class)
            ->fillForm(['name' => 'New Barista', 'email' => 'barista@example.com', 'password' => 'Str0ng-pass!', 'role' => 'branch_staff', 'branch_id' => $this->branchA->id])
            ->call('create')
            ->assertHasNoFormErrors();

        $barista = User::query()->where('email', 'barista@example.com')->sole();
        $this->assertSame(UserRole::BranchStaff, $barista->role);
        $this->assertSame([$this->branchA->id], $barista->accessibleBranchIds());

        Livewire::test(CreateUser::class)
            ->fillForm(['name' => 'Sneaky', 'email' => 'sneaky@example.com', 'password' => 'Str0ng-pass!', 'role' => 'super_admin'])
            ->call('create')
            ->assertHasFormErrors(['role']);

        $this->assertFalse(User::query()->where('email', 'sneaky@example.com')->exists());
    }

    public function test_branch_admin_user_list_is_limited_to_own_staff(): void
    {
        $admin = User::factory()->branchAdmin($this->branchA)->create();
        $ownStaff = User::factory()->staff($this->branchA)->create();
        $otherStaff = User::factory()->staff($this->branchB)->create();
        $otherAdmin = User::factory()->branchAdmin($this->branchA)->create();
        $customer = User::factory()->create();

        $this->actingAs($admin);

        Livewire::test(ListUsers::class)
            ->assertCanSeeTableRecords([$ownStaff])
            ->assertCanNotSeeTableRecords([$otherStaff, $otherAdmin, $customer]);

        $this->get("/admin/users/{$otherStaff->id}/edit")->assertNotFound();
    }

    public function test_service_level_escalation_guards(): void
    {
        $service = app(BranchStaffService::class);
        $admin = User::factory()->branchAdmin($this->branchA)->create();
        $staffB = User::factory()->staff($this->branchB)->create();

        $attempts = [
            fn () => $service->createMember($admin, ['name' => 'x', 'email' => 'x@example.com', 'password' => 'secret123'], UserRole::BranchAdmin, $this->branchA),
            fn () => $service->createMember($admin, ['name' => 'y', 'email' => 'y@example.com', 'password' => 'secret123'], UserRole::BranchStaff, $this->branchB),
            fn () => $service->assign($admin, $staffB, UserRole::BranchStaff, $this->branchA),
            fn () => $service->assign($admin, $admin, UserRole::SuperAdmin, null),
            fn () => $service->assign(User::factory()->staff($this->branchA)->create(), $staffB, UserRole::Customer, null),
        ];

        foreach ($attempts as $i => $attempt) {
            try {
                $attempt();
                $this->fail("Escalation attempt #{$i} was not rejected.");
            } catch (AuthorizationException|InvalidAssignment) {
                $this->addToAssertionCount(1);
            }
        }

        $this->assertSame(UserRole::BranchAdmin, $admin->fresh()->role);
        $this->assertSame([$this->branchB->id], $staffB->fresh()->accessibleBranchIds());
    }

    public function test_super_admin_reassignment_is_single_branch_and_audited(): void
    {
        $super = User::factory()->superAdmin()->create();
        $admin = User::factory()->branchAdmin($this->branchA)->create();

        app(BranchStaffService::class)->assign($super, $admin, UserRole::BranchAdmin, $this->branchB);

        $this->assertSame([$this->branchB->id], $admin->fresh()->accessibleBranchIds());
        $log = AuditLog::query()->where('action', 'user.role_assigned')->sole();
        $this->assertSame($super->id, $log->user_id);
        $this->assertSame([$this->branchA->id], $log->properties['before']['branch_ids']);
    }

    public function test_branch_admin_can_edit_profile_fields_but_not_identity_fields(): void
    {
        $admin = User::factory()->branchAdmin($this->branchA)->create();
        $originalName = $this->branchA->name;

        app(BranchService::class)->update($admin, $this->branchA, ['tagline' => 'New tagline', 'name' => 'Hijacked', 'province_id' => $this->branchB->province_id, 'status' => 'inactive']);

        $fresh = $this->branchA->fresh();
        $this->assertSame('New tagline', $fresh->tagline);
        $this->assertSame($originalName, $fresh->name);
        $this->assertSame($this->branchA->province_id, $fresh->province_id);

        $this->expectException(AuthorizationException::class);
        app(BranchService::class)->update($admin, $this->branchB, ['tagline' => 'x']);
    }
}
