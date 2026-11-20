<?php

declare(strict_types=1);

namespace Tests\Feature\Staff;

use App\Enums\Handover\ItemCondition;
use App\Enums\Reservation\ReservationStatus;
use App\Enums\User\Permission;
use App\Enums\User\UserRole;
use App\Filament\Resources\InventoryTemplates\Pages\CreateInventoryTemplate;
use App\Filament\Resources\InventoryTemplates\Pages\EditInventoryTemplate;
use App\Livewire\Handover\SignHandover;
use App\Livewire\Staff\HandoverChecklist;
use App\Livewire\Staff\ReservationDetail;
use App\Models\InventoryTemplate;
use App\Models\User;
use App\Services\Handover\HandoverService;
use App\Services\Handover\InventoryTemplateService;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Concerns\BuildsCampeFixtures;
use Tests\TestCase;

final class StaffPortalTest extends TestCase
{
    use BuildsCampeFixtures;
    use RefreshDatabase;

    public function test_roles_and_portal_access(): void
    {
        $branch = $this->branch();

        $this->assertFalse(UserRole::BranchStaff->canAccessAdmin());
        $this->assertTrue(UserRole::BranchStaff->canAccessStaff());
        $this->assertFalse(UserRole::Customer->canAccessStaff());
        $this->assertFalse(UserRole::BranchStaff->hasPermission(Permission::PosDiscount));
        $this->assertFalse(UserRole::BranchStaff->hasPermission(Permission::PaymentsRecordOffline));
        $this->assertFalse(UserRole::BranchStaff->hasPermission(Permission::ReportsBranch));
        $this->assertFalse(UserRole::BranchStaff->hasPermission(Permission::RefundsCreate));
        $this->assertFalse(UserRole::BranchStaff->hasPermission(Permission::HandoverResolve));
        $this->assertFalse(UserRole::BranchStaff->hasPermission(Permission::InventoryManage));

        $staff = User::factory()->staff($branch)->create();
        $this->actingAs($staff)->get('/staff')->assertRedirect('/staff/dashboard');
        foreach (['dashboard', 'pos', 'orders', 'reservations', 'check-in', 'check-out', 'receipts', 'reports'] as $page) {
            $this->actingAs($staff)->get("/staff/$page")->assertOk();
        }
        $this->actingAs($staff)->get('/admin')->assertForbidden();

        $this->actingAs(User::factory()->branchAdmin($branch)->create())->get('/staff/dashboard')->assertOk();
        $this->actingAs(User::factory()->superAdmin()->create())->get('/staff/dashboard?branch='.$branch->id)->assertOk();
        $this->actingAs($this->customer())->get('/staff/dashboard')->assertForbidden();
        $this->actingAs(User::factory()->staff($branch)->inactive()->create())->get('/staff/dashboard')->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => UserRole::BranchStaff]))->get('/staff/dashboard')->assertForbidden(); // no branch
    }

    public function test_guests_are_sent_to_login(): void
    {
        $this->get('/staff/dashboard')->assertRedirect(route('login'));
        $this->get('/staff/pos')->assertRedirect(route('login'));
    }

    public function test_login_sends_staff_to_the_portal(): void
    {
        $staff = User::factory()->staff($this->branch())->create(['password' => bcrypt('secret-pass')]);

        $this->post(route('login'), ['email' => $staff->email, 'password' => 'secret-pass'])->assertRedirect(route('staff.dashboard'));
    }

    public function test_cross_branch_access_is_refused_everywhere(): void
    {
        $a = $this->branch(['name' => 'Campe A']);
        $b = $this->branch(['name' => 'Campe B']);
        $staffA = User::factory()->staff($a)->create();
        $reservationB = $this->book($this->accommodationType($b), $this->stay(0, 1), null);

        $this->actingAs($staffA)->get('/staff/dashboard?branch='.$b->id)->assertForbidden();
        $this->actingAs($staffA)->get(route('staff.reservations.show', $reservationB))->assertNotFound();
        $this->actingAs($staffA)->get('/staff/reservations?q='.$reservationB->code)->assertOk()
            ->assertDontSee(route('staff.reservations.show', $reservationB))->assertSee('Không có đặt chỗ nào');

        $template = InventoryTemplate::query()->create(['branch_id' => $b->id, 'accommodation_type_id' => $reservationB->accommodation_type_id, 'name' => 'M']);
        $template->items()->create(['name' => 'Remote']);
        $handoverB = app(HandoverService::class)->startCheckIn(User::factory()->staff($b)->create(), $reservationB);

        $this->actingAs($staffA)->get(route('staff.handovers.show', $handoverB))->assertNotFound();
        $this->actingAs($staffA)->get(route('staff.handovers.customer', $handoverB))->assertNotFound();
        $this->actingAs($staffA)->get(route('staff.handovers.pdf', $handoverB))->assertNotFound();
    }

    public function test_reservation_screen_runs_the_full_check_in_through_livewire(): void
    {
        Storage::fake('local');
        $branch = $this->branch();
        $type = $this->accommodationType($branch);
        $template = InventoryTemplate::query()->create(['branch_id' => $branch->id, 'accommodation_type_id' => $type->id, 'name' => 'Mẫu']);
        $template->items()->createMany([['name' => 'Remote'], ['name' => 'Gối', 'standard_quantity' => 2]]);
        $reservation = $this->book($type, $this->stay(0, 2));
        $staff = User::factory()->staff($branch)->create();

        $this->actingAs($staff);
        Livewire::test(ReservationDetail::class, ['reservation' => $reservation])
            ->assertSee('Lập biên bản nhận phòng')
            ->call('checkInWithoutHandover')
            ->assertSee('hãy lập biên bản');
        $this->assertSame(ReservationStatus::Confirmed, $reservation->fresh()->status);

        Livewire::test(ReservationDetail::class, ['reservation' => $reservation])->call('startCheckIn')->assertRedirect();
        $handover = $reservation->handovers()->sole();

        $items = $handover->items()->get();
        Livewire::test(HandoverChecklist::class, ['handover' => $handover])
            ->call('setCondition', $items[0]->id, ItemCondition::Good->value)
            ->call('lock')->assertSee('mục bắt buộc chưa kiểm tra')
            ->call('markRestGood')
            ->call('lock')->assertSee('Mời khách kiểm tra và ký');

        // Guest signs on the staff device: identity confirmation required.
        Livewire::test(SignHandover::class, ['handover' => $handover->fresh(), 'mode' => 'in_person'])
            ->call('sign', HandoverTest::signature())->assertSee('đối chiếu giấy tờ')
            ->set('identityChecked', true)
            ->call('sign', HandoverTest::signature())->assertSet('done', true);

        Livewire::test(HandoverChecklist::class, ['handover' => $handover->fresh()])
            ->call('signStaff', HandoverTest::signature())
            ->assertRedirect(route('staff.reservations.show', $reservation));

        $this->assertSame(ReservationStatus::CheckedIn, $reservation->fresh()->status);
        $this->get(route('staff.handovers.pdf', $handover))->assertOk()->assertDownload();
        $this->actingAs($reservation->user)->get(route('handover.pdf', $handover))->assertOk();
        $this->actingAs($this->customer())->get(route('handover.pdf', $handover))->assertNotFound();
    }

    public function test_admin_reservation_page_shows_the_handover(): void
    {
        Storage::fake('local');
        $branch = $this->branch();
        $type = $this->accommodationType($branch);
        $template = InventoryTemplate::query()->create(['branch_id' => $branch->id, 'accommodation_type_id' => $type->id, 'name' => 'Mẫu']);
        $template->items()->createMany([['name' => 'Đèn bàn'], ['name' => 'Khăn tắm', 'standard_quantity' => 2]]);
        $reservation = $this->book($type, $this->stay(0, 2));
        $staff = User::factory()->staff($branch)->create();
        $admin = User::factory()->branchAdmin($branch)->create();

        $this->actingAs($admin)->get("/admin/reservations/{$reservation->code}")->assertOk()
            ->assertSee('Biên bản bàn giao &amp; kiểm kê', false)->assertSee('Chưa có biên bản');

        $svc = app(HandoverService::class);
        $handover = $svc->startCheckIn($staff, $reservation);
        foreach ($handover->items()->get() as $item) {
            $svc->recordItem($staff, $item, $item->expected_quantity, ItemCondition::Good, $item->name === 'Đèn bàn' ? 'Trầy nhẹ chân đèn' : null);
        }
        $svc->lock($staff, $handover);
        $svc->signAsCustomer($handover, HandoverTest::signature(), 'Nguyễn Khách', $staff, identityChecked: true);
        $svc->signAsStaff($staff, $handover, HandoverTest::signature());

        $this->actingAs($admin)->get("/admin/reservations/{$reservation->code}")->assertOk()
            ->assertSee('Bàn giao nhận phòng')->assertSee('Đã ký hoàn tất')
            ->assertSee('Đèn bàn')->assertSee('Khăn tắm')->assertSee('Trầy nhẹ chân đèn')
            ->assertSee('Nguyễn Khách')->assertSee('Nội dung khớp mã băm')
            ->assertSee(route('staff.handovers.pdf', $handover), false);

        // Another branch's admin still cannot open the reservation.
        $this->actingAs(User::factory()->branchAdmin($this->branch())->create())->get("/admin/reservations/{$reservation->code}")->assertNotFound();
    }

    public function test_reports_hide_sales_without_branch_report_permission(): void
    {
        $branch = $this->branch();

        $this->actingAs(User::factory()->staff($branch)->create())->get('/staff/reports')->assertOk()->assertDontSee('Doanh thu POS');
        $this->actingAs(User::factory()->branchAdmin($branch)->create())->get('/staff/reports')->assertOk()->assertSee('Doanh thu POS');
    }

    public function test_admin_creates_and_edits_a_template_through_filament(): void
    {
        $branch = $this->branch();
        $type = $this->accommodationType($branch);
        $this->actingAs(User::factory()->branchAdmin($branch)->create());
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::test(CreateInventoryTemplate::class)
            ->fillForm([
                'branch_id' => $branch->id,
                'name' => 'Lều tiêu chuẩn',
                'accommodation_type_id' => $type->id,
                'items' => [
                    ['name' => 'Remote', 'standard_quantity' => 1, 'unit' => 'cái', 'expected_condition' => ItemCondition::Good, 'is_required' => true],
                    ['name' => 'Khăn tắm', 'standard_quantity' => 2, 'unit' => 'cái', 'expected_condition' => ItemCondition::Used, 'is_required' => false],
                ],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $template = InventoryTemplate::query()->sole();
        $this->assertSame([ItemCondition::Good, ItemCondition::Used], $template->items->pluck('expected_condition')->all());

        Livewire::test(EditInventoryTemplate::class, ['record' => $template->getRouteKey()])
            ->assertFormSet(['name' => 'Lều tiêu chuẩn'])
            ->fillForm(['name' => 'Lều tiêu chuẩn v2'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('Lều tiêu chuẩn v2', $template->fresh()->name);
        $this->assertSame(2, $template->items()->count());
    }

    public function test_inventory_templates_are_admin_managed_and_branch_scoped(): void
    {
        $a = $this->branch();
        $b = $this->branch();
        $typeB = $this->accommodationType($b);
        $admin = User::factory()->branchAdmin($a)->create();

        $this->actingAs($admin)->get('/admin/inventory-templates')->assertOk();
        $this->actingAs(User::factory()->staff($a)->create())->get('/admin/inventory-templates')->assertForbidden();

        $this->expectException(AuthorizationException::class);
        app(InventoryTemplateService::class)->create($admin, [
            'branch_id' => $b->id, 'accommodation_type_id' => $typeB->id, 'name' => 'X', 'items' => [['name' => 'Remote']],
        ]);
    }
}
