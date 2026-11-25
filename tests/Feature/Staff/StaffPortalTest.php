<?php

declare(strict_types=1);

namespace Tests\Feature\Staff;

use App\Enums\Handover\ItemCondition;
use App\Enums\Payment\PaymentMethod;
use App\Enums\Payment\PaymentStatus;
use App\Enums\Reservation\ReservationStatus;
use App\Enums\User\Permission;
use App\Enums\User\UserRole;
use App\Exceptions\Domain\PaymentException;
use App\Filament\Resources\InventoryTemplates\Pages\CreateInventoryTemplate;
use App\Filament\Resources\InventoryTemplates\Pages\EditInventoryTemplate;
use App\Livewire\Handover\SignHandover;
use App\Livewire\Staff\HandoverChecklist;
use App\Livewire\Staff\ReservationDetail;
use App\Models\AuditLog;
use App\Models\InventoryTemplate;
use App\Models\Order;
use App\Models\User;
use App\Services\Handover\HandoverService;
use App\Services\Handover\InventoryTemplateService;
use App\Services\Payment\PaymentService;
use App\Services\Payment\PaymentSettingsService;
use App\Services\Staff\StayWorkflowService;
use App\Services\Stay\FolioService;
use App\Support\Money;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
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
            ->assertSee('Bắt đầu kiểm kê')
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

    public function test_stay_workflow_guides_the_desk_with_money(): void
    {
        $branch = $this->branch();
        $type = $this->accommodationType($branch, price: '1000000.00');
        $template = InventoryTemplate::query()->create(['branch_id' => $branch->id, 'accommodation_type_id' => $type->id, 'name' => 'Mẫu']);
        $template->items()->create(['name' => 'Remote']);
        $reservation = $this->book($type, $this->stay(0, 2)); // 2 nights, pay at branch
        $staff = User::factory()->staff($branch)->create();

        $flow = app(StayWorkflowService::class)->for($reservation->fresh());
        $states = collect($flow['steps'])->pluck('state', 'key');
        $this->assertSame('done', $states['booking']);
        $this->assertSame('current', $states['room'], 'No unit yet: assigning is the next job');
        $this->assertSame('todo', $states['inventory_in']);
        $this->assertTrue($flow['money']['balance']->equals(Money::of(2000000)));
        $this->assertStringContainsString('2.000.000', collect($flow['steps'])->firstWhere('key', 'payment_in')['detail']);

        $this->actingAs($staff);
        Livewire::test(ReservationDetail::class, ['reservation' => $reservation])
            ->assertSee('Việc cần làm')->assertSee('Còn phải thu')->assertSee('Gán chỗ tự động')
            ->assertSee('Xác nhận đã nhận tiền mặt')
            ->call('assignUnits')->assertSee('Đã gán chỗ');

        $this->assertSame('current', collect(app(StayWorkflowService::class)->for($reservation->fresh())['steps'])->pluck('state', 'key')['inventory_in']);

        // Desk staff collect cash through the same screen (PaymentService, audited): change is shown.
        Livewire::test(ReservationDetail::class, ['reservation' => $reservation])
            ->set('deskAmount', '2.000.000')->set('deskTendered', '2.500.000')->set('deskMethod', 'cash')
            ->call('collectPayment')->assertSee('Đã thu 2.000.000')->assertSee('tiền thối 500.000');
        $cash = $reservation->payments()->where('method', PaymentMethod::Cash)->sole();
        $this->assertSame($staff->id, $cash->recorded_by);
        $this->assertSame('2500000.00', $cash->tendered_amount);
        $this->assertTrue(AuditLog::query()->where('action', 'payment.collected_at_desk')->exists());
        $flow = app(StayWorkflowService::class)->for($reservation->fresh());
        $this->assertTrue($flow['money']['balance']->isZero());
        $this->assertSame('done', collect($flow['steps'])->pluck('state', 'key')['payment_in']);
    }

    public function test_desk_qr_needs_vietqr_and_never_marks_paid(): void
    {
        $branch = $this->branch();
        $reservation = $this->book($this->accommodationType($branch), $this->stay(0, 1));
        $staff = User::factory()->staff($branch)->create();

        app(PaymentSettingsService::class)->updateVietQr(User::factory()->superAdmin()->create(), [
            'enabled' => true, 'bank_bin' => '970422', 'account_number' => '0981772022', 'account_name' => 'Campe', 'sepay_webhook_token' => null,
        ]);
        $this->app->forgetScopedInstances();

        $this->actingAs($staff);
        Livewire::test(ReservationDetail::class, ['reservation' => $reservation])
            ->call('showPaymentQr')->assertSee('Khách quét để chuyển');
        $payment = $reservation->payments()->latest('id')->first();
        $this->assertSame(PaymentStatus::Pending, $payment->status);

        $this->expectException(AuthorizationException::class);
        app(PaymentService::class)->openDeskBalanceQr(User::factory()->staff($this->branch())->create(), $reservation);
    }

    public function test_desk_collection_rules(): void
    {
        Storage::fake('local');
        $branch = $this->branch();
        $reservation = $this->book($this->accommodationType($branch, price: '500000.00'), $this->stay(0, 1));
        $svc = app(PaymentService::class);
        $staff = User::factory()->staff($branch)->create();
        $m = fn (int $v) => Money::of($v);

        foreach ([
            fn () => $svc->collectAtDesk($staff, $reservation, $m(600000), PaymentMethod::Cash),                // above balance
            fn () => $svc->collectAtDesk($staff, $reservation, $m(100000), PaymentMethod::BankTransfer),        // transfer without proof
            fn () => $svc->collectAtDesk($staff, $reservation, $m(300000), PaymentMethod::Cash, null, $m(200000)), // tendered < amount
        ] as $attempt) {
            try {
                $attempt();
                $this->fail('Should be refused');
            } catch (PaymentException) {
            }
        }

        try {
            $svc->collectAtDesk(User::factory()->staff($this->branch())->create(), $reservation, $m(100000), PaymentMethod::Cash);
            $this->fail('Cross-branch');
        } catch (AuthorizationException) {
        }

        // Partial cash, then the rest by transfer with a screenshot.
        $svc->collectAtDesk($staff, $reservation, $m(200000), PaymentMethod::Cash);
        $svc->collectAtDesk($staff, $reservation, $m(300000), PaymentMethod::BankTransfer, UploadedFile::fake()->image('ck.jpg'));
        $this->assertTrue(app(FolioService::class)->for($reservation->fresh())->isSettled());
        $transfer = $reservation->payments()->where('method', PaymentMethod::BankTransfer)->sole();
        $this->actingAs(User::factory()->branchAdmin($branch)->create())->get("/admin/reservations/{$reservation->code}")
            ->assertOk()->assertSee('Xem ảnh giao dịch')->assertSee(route('staff.payments.proof', $transfer->reference), false);
        $this->assertFalse(UserRole::Customer->hasPermission(Permission::PaymentsCollectDesk));
        $this->assertTrue(UserRole::BranchStaff->hasPermission(Permission::PaymentsCollectDesk));
    }

    public function test_sidebar_groups_stays_and_drinks(): void
    {
        $branch = $this->branch();
        $this->book($this->accommodationType($branch), $this->stay(0, 1));

        $this->actingAs(User::factory()->staff($branch)->create())->get('/staff/dashboard')->assertOk()
            ->assertSee('Việc cần xử lý')
            ->assertSeeInOrder(['Lưu trú', 'Đặt chỗ', 'Đồ uống', 'Bán hàng (POS)', 'Đơn hàng', 'Tổng hợp'])
            ->assertSee('1 việc chờ');
        $this->get('/staff/check-in')->assertOk()->assertSee('Kiểm kê &amp; giao phòng', false);
    }

    public function test_reports_hide_sales_without_branch_report_permission(): void
    {
        $branch = $this->branch();
        $reservation = $this->book($this->accommodationType($branch), $this->stay(0, 1));
        $reservation->forceFill(['checked_in_at' => now()])->save();

        $this->actingAs(User::factory()->staff($branch)->create())->get('/staff/reports')->assertOk()
            ->assertSee('Nhận và trả phòng theo ngày')->assertSee('Nhận phòng 1')->assertSee('Số liệu từng ngày')->assertDontSee('Doanh thu POS');
        $this->actingAs(User::factory()->branchAdmin($branch)->create())->get('/staff/reports')->assertOk()->assertSee('Doanh thu POS');
    }

    public function test_receipts_paginate_old_orders_and_filter_stays_within_the_branch(): void
    {
        $branch = $this->branch();
        $older = Order::factory()->create(['branch_id' => $branch->id, 'created_at' => now()->subDays(2)]);
        Order::factory()->count(25)->create(['branch_id' => $branch->id]);
        $other = Order::factory()->create();
        $reservation = $this->book($this->accommodationType($branch), $this->stay(0, 1));
        $this->actingAs(User::factory()->staff($branch)->create());

        $this->get(route('staff.receipts'))->assertOk()->assertSee('26 kết quả')->assertDontSee($older->code);
        $this->get(route('staff.receipts', ['page' => 2]))->assertOk()->assertSee($older->code)->assertDontSee($other->code);
        $this->get(route('staff.receipts', ['loai' => 'stays', 'q' => $reservation->code]))->assertOk()
            ->assertSee($reservation->code)->assertSee('Hóa đơn lưu trú')->assertDontSee($older->code);
        $this->get(route('staff.receipts', ['q' => $other->code]))->assertOk()->assertSee('Không tìm thấy hóa đơn phù hợp.');
        $this->get(route('staff.receipts', ['ngay' => 'sai']))->assertOk()->assertSee('Chọn ngày hợp lệ');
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
