<?php

declare(strict_types=1);

namespace Tests\Feature\Staff;

use App\Filament\Pages\WorkforceSchedule;
use App\Models\Branch;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

final class WorkforceTest extends TestCase
{
    use RefreshDatabase;

    public function test_overnight_schedule_and_verified_attendance(): void
    {
        $branch = Branch::factory()->create(['timezone' => 'Asia/Bangkok', 'latitude' => 11.95, 'longitude' => 108.45]);
        $admin = User::factory()->branchAdmin($branch)->create();
        $staff = User::factory()->staff($branch)->create();
        $other = User::factory()->staff($branch)->create();
        $this->travelTo(now()->parse('2026-11-23 15:55 UTC'));

        $this->actingAs($admin);
        $schedule = $this->schedule();
        $schedule->callAction('createTemplate', data: [
            'name' => 'Ca đêm', 'starts_at' => '23:00', 'ends_at' => '07:00',
            'break_minutes' => 30, 'paid_break' => false, 'early_minutes' => 15, 'grace_minutes' => 5,
        ])->assertHasNoActionErrors();
        $template = DB::table('workforce_templates')->sole();
        $assignment = ['user_id' => $staff->id, 'template_id' => $template->id, 'date' => '2026-11-23', 'end_date' => '2026-11-23'];
        $schedule->callAction('assignShift', data: $assignment)->assertHasNoActionErrors();
        $schedule->callAction('assignShift', data: $assignment)->assertHasActionErrors(['date']);
        $shift = DB::table('workforce_shifts')->sole();
        $this->assertSame('2026-11-24 00:00:00', $shift->ends_at);

        $this->actingAs($staff)->get(route('staff.attendance'))->assertOk()->assertDontSee('Ca đêm');
        $this->actingAs($admin);
        $this->schedule()->callAction('publishShift', arguments: ['shift' => $shift->id])->assertHasNoActionErrors();
        $proof = ['shift_id' => $shift->id, 'purpose' => 'in', 'latitude' => 11.95, 'longitude' => 108.45, 'accuracy' => 10];
        $this->actingAs($other)->postJson($this->url($branch, 'punch'), $proof + ['user_id' => $staff->id])->assertNotFound();
        $this->actingAs($staff)->get(route('staff.attendance'))->assertOk()
            ->assertSee('@submit.prevent="punch($el)"', false)->assertSee('name="latitude"', false)
            ->assertSee('Ca tiếp theo')->assertSee('Còn 5 phút')
            ->assertSee('Lịch làm việc · 11/2026')->assertSee('Ca đêm')->assertSee('23:00–07:00')
            ->assertSee('Chi tiết ca làm')->assertSee('aria-haspopup="dialog"', false)->assertDontSee('Danh sách ca');
        $this->get(route('staff.attendance', ['open' => $shift->id]))->assertOk()->assertSee('data-open-date="2026-11-23"', false);
        $this->actingAs($other)->get(route('staff.attendance', ['open' => $shift->id]))
            ->assertOk()->assertSee('Ca đêm')->assertSee('data-open-date=""', false)
            ->assertDontSee('Ca tiếp theo')->assertDontSee('Ca hiện tại')
            ->assertDontSee('Gửi yêu cầu cho quản lý')->assertDontSee('name="purpose"', false);
        $this->actingAs($staff);
        $this->get(route('staff.attendance', ['month' => '2026-12']))->assertOk()
            ->assertSee('Ca tiếp theo')->assertSee('Còn 5 phút')->assertDontSee('23:00–07:00');
        $this->postJson($this->url($branch, 'punch'), array_replace($proof, ['accuracy' => 150]))->assertJsonValidationErrors('location');
        $this->postJson($this->url($branch, 'punch'), array_replace($proof, ['latitude' => 12]))->assertJsonValidationErrors('location');
        $this->postJson($this->url($branch, 'punch'), ['shift_id' => $shift->id, 'purpose' => 'in'])->assertJsonValidationErrors('location');
        $this->withHeader('User-Agent', 'Campe Test Desktop')->post($this->url($branch, 'punch'), $proof)
            ->assertSessionHasNoErrors()->assertRedirect()->assertCookie('campe_workforce_browser');
        $this->postJson($this->url($branch, 'punch'), $proof)->assertUnprocessable();
        $this->travelTo(now()->parse('2026-11-24 00:12 UTC'));
        $this->actingAs(User::factory()->superAdmin()->create());
        $this->schedule()->set('branchId', (string) $branch->id)->assertSee('Cấu hình GPS')
            ->callAction('gpsSettings', data: ['gps_required' => false, 'radius' => 100, 'accuracy' => 50])->assertHasNoActionErrors();
        $this->actingAs($staff)->get(route('staff.attendance', ['open' => $shift->id]))->assertOk()
            ->assertSee('Ca hiện tại')->assertDontSee('Ca tiếp theo')
            ->assertSee('name="purpose" value="out"', false)->assertDontSee('@submit.prevent="punch($el)"', false)
            ->assertDontSee('name="latitude"', false);
        $this->actingAs($staff)->withHeader('User-Agent', 'Campe Test Mobile')
            ->post($this->url($branch, 'punch'), ['shift_id' => $shift->id, 'purpose' => 'out'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('workforce_attendance', ['shift_id' => $shift->id, 'clock_out_at' => '2026-11-24 00:12:00']);
        $this->get(route('staff.attendance'))->assertOk()->assertSee('12 phút sau ca')->assertDontSee('Ca hiện tại');
        $this->get(route('staff.attendance'))->assertOk()->assertSee('Bảng công của bạn')->assertSee('Trả 07:12');
        $overtime = ['shift_id' => $shift->id, 'kind' => 'overtime', 'reason' => 'Hoàn tất bàn giao.', 'overtime_minutes' => 10];
        $this->postJson($this->url($branch, 'request'), array_replace($overtime, ['overtime_minutes' => 13]))
            ->assertJsonValidationErrors('overtime_minutes');
        $this->post($this->url($branch, 'request'), $overtime)->assertSessionHasNoErrors();
        $this->actingAs($admin)->post($this->url($branch, 'review'), [
            'request_id' => DB::table('workforce_requests')->sole()->id, 'approved' => true,
        ])->assertSessionHasNoErrors();
        $this->get(route('staff.attendance'))->assertOk()->assertSee('Trình duyệt khác lần trước')
            ->assertSee('Campe Test Desktop')->assertSee('Campe Test Mobile');
        $csv = $this->get(route('staff.attendance', ['export' => 'csv']))->assertOk()->streamedContent();
        $this->assertStringContainsString('23/11/2026 23:00', $csv);
        $this->assertStringContainsString(',10', $csv);
        $this->actingAs($staff);

        $this->post($this->url($branch, 'request'), [
            'shift_id' => $shift->id, 'kind' => 'correction', 'reason' => 'Quản lý kiểm tra lại giờ về.',
            'proposed_in' => '2026-11-23T23:00', 'proposed_out' => '2026-11-24T07:00',
        ])->assertSessionHasNoErrors();
        $review = ['request_id' => DB::table('workforce_requests')->where('kind', 'correction')->sole()->id, 'approved' => true];
        $this->postJson($this->url($branch, 'review'), $review)->assertForbidden();
        $this->get(route('staff.attendance'))->assertOk()->assertSee('Điều chỉnh chờ duyệt');
        $this->actingAs($admin);
        $this->schedule()->call('toggleTimesheet')->assertSee('Bảng công')->assertSee('Trả 07:12')
            ->assertSee('Điều chỉnh chờ duyệt')
            ->callAction('reviewCorrection', arguments: ['request' => $review['request_id'], 'approved' => true])->assertHasNoActionErrors()
            ->assertSee('Điều chỉnh đã duyệt')->assertSee('Trả 07:00');
        $this->postJson($this->url($branch, 'review'), $review)->assertUnprocessable();
        $this->get(route('staff.attendance', ['day' => '2026-11-23']))->assertOk()->assertSee('Điều chỉnh đã duyệt');
        $this->assertDatabaseHas('workforce_attendance', ['shift_id' => $shift->id, 'clock_out_at' => '2026-11-24 00:12:00']);
        $this->assertDatabaseHas('audit_logs', ['branch_id' => $branch->id, 'action' => 'workforce.verification_failed']);
    }

    public function test_branch_scope_and_invalid_input(): void
    {
        $branch = Branch::factory()->create();
        $other = Branch::factory()->create();
        $admin = User::factory()->branchAdmin($branch)->create();
        $staff = User::factory()->staff($branch)->create();

        $this->actingAs($admin)->get(route('staff.attendance', ['branch' => $other->id]))->assertForbidden();
        $this->postJson($this->url($branch, 'template'), [])->assertNotFound();
        $this->get('/admin/workforce-schedule')->assertOk()->assertSee('Lịch làm việc')->assertDontSee('Cổng vận hành & POS');
        $this->schedule()->callAction('createTemplate', data: ['name' => ''])->assertHasActionErrors(['name']);
        $this->schedule()->set('branchId', (string) $other->id)->assertForbidden();
        $this->schedule()->assertDontSee('Cấu hình GPS');
        $this->postJson($this->url($branch, 'settings'), ['gps_required' => 0])->assertNotFound();
        $this->actingAs($staff)->postJson($this->url($branch, 'settings'), ['gps_required' => 0])->assertNotFound();
        $this->get('/admin/workforce-schedule')->assertForbidden();
        $this->actingAs(User::factory()->create())->get(route('staff.attendance'))->assertForbidden();
    }

    public function test_shift_swap_requires_recipient_consent_and_manager_approval(): void
    {
        $branch = Branch::factory()->create(['timezone' => 'Asia/Bangkok']);
        $admin = User::factory()->branchAdmin($branch)->create();
        $sender = User::factory()->staff($branch)->create();
        $receiver = User::factory()->staff($branch)->create();
        $stranger = User::factory()->staff($branch)->create();
        $this->travelTo(now()->parse('2026-11-23 03:00 UTC'));
        $this->actingAs($admin);
        $schedule = $this->schedule();
        $schedule->callAction('createTemplate', data: [
            'name' => 'Ca sáng', 'starts_at' => '07:00', 'ends_at' => '15:00',
            'break_minutes' => 0, 'paid_break' => false, 'early_minutes' => 15, 'grace_minutes' => 5,
        ])->assertHasNoActionErrors();
        foreach ([$sender->id => '2026-11-24', $receiver->id => '2026-11-25'] as $userId => $date) {
            $schedule->callAction('assignShift', data: [
                'user_id' => $userId, 'template_id' => DB::table('workforce_templates')->sole()->id, 'date' => $date, 'end_date' => $date,
            ])->assertHasNoActionErrors();
            $schedule->callAction('publishShift', arguments: [
                'shift' => DB::table('workforce_shifts')->where('user_id', $userId)->sole()->id,
            ])->assertHasNoActionErrors();
        }
        $offered = DB::table('workforce_shifts')->where('user_id', $sender->id)->sole();
        $requested = DB::table('workforce_shifts')->where('user_id', $receiver->id)->sole();
        $this->actingAs($sender)->post($this->url($branch, 'swap'), [
            'shift_id' => $offered->id, 'swap_code' => $requested->swap_code, 'reason' => 'Đổi lịch cá nhân.',
        ])->assertSessionHasNoErrors();
        $decision = ['swap_id' => DB::table('workforce_swaps')->sole()->id, 'approved' => true];
        $this->actingAs($admin)->postJson($this->url($branch, 'swap-review'), $decision)->assertJsonValidationErrors('swap');
        $this->actingAs($stranger)->postJson($this->url($branch, 'swap-reply'), $decision)->assertNotFound();
        $this->actingAs($receiver)->post($this->url($branch, 'swap-reply'), $decision)->assertSessionHasNoErrors();
        $this->actingAs($admin)->post($this->url($branch, 'swap-review'), $decision)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('workforce_shifts', ['id' => $offered->id, 'user_id' => $receiver->id]);
        $this->assertDatabaseHas('workforce_shifts', ['id' => $requested->id, 'user_id' => $sender->id]);
        $this->get(route('staff.attendance'))->assertOk()->assertSee('Đã đổi ca');
    }

    public function test_assigns_each_day_in_date_range_and_rolls_back_on_conflict(): void
    {
        $branch = Branch::factory()->create(['timezone' => 'Asia/Bangkok']);
        $staff = User::factory()->staff($branch)->create();
        $this->actingAs(User::factory()->branchAdmin($branch)->create());
        $schedule = $this->schedule();
        $schedule->callAction('createTemplate', data: [
            'name' => 'Ca đêm', 'starts_at' => '23:00', 'ends_at' => '07:00',
            'break_minutes' => 0, 'paid_break' => false, 'early_minutes' => 15, 'grace_minutes' => 5,
        ])->assertHasNoActionErrors();

        $assignment = ['user_id' => $staff->id, 'template_id' => DB::table('workforce_templates')->sole()->id];
        $schedule->callAction('assignShift', data: $assignment + ['date' => '2026-12-02', 'end_date' => '2026-12-01'])
            ->assertHasActionErrors(['end_date']);
        $this->schedule()->callAction('assignShift', data: $assignment + ['date' => '2026-12-01', 'end_date' => '2026-12-03'])
            ->assertHasNoActionErrors();
        $this->assertSame(
            ['2026-12-01 16:00:00', '2026-12-02 16:00:00', '2026-12-03 16:00:00'],
            DB::table('workforce_shifts')->orderBy('starts_at')->pluck('starts_at')->all(),
        );
        $this->assertDatabaseHas('workforce_shifts', ['starts_at' => '2026-12-03 16:00:00', 'ends_at' => '2026-12-04 00:00:00', 'published_at' => null]);

        $this->schedule()->callAction('assignShift', data: $assignment + ['date' => '2026-11-30', 'end_date' => '2026-12-01'])
            ->assertHasActionErrors(['date']);
        $this->assertDatabaseCount('workforce_shifts', 3);
        $this->assertSame(3, DB::table('audit_logs')->where('action', 'workforce.shift_assigned')->count());

        $originalId = $assignment['template_id'];
        $this->schedule()->callAction('editTemplate', arguments: ['template' => $originalId], data: [
            'name' => 'Ca đêm cập nhật', 'starts_at' => '22:00', 'ends_at' => '06:00',
            'break_minutes' => 15, 'paid_break' => false, 'early_minutes' => 10, 'grace_minutes' => 5,
        ])->assertHasNoActionErrors();
        $replacement = DB::table('workforce_templates')->whereNull('archived_at')->sole();
        $this->assertSame('Ca đêm cập nhật', $replacement->name);
        $this->assertNotNull(DB::table('workforce_templates')->where('id', $originalId)->value('archived_at'));
        $this->assertDatabaseHas('workforce_shifts', ['template_id' => $originalId, 'starts_at' => '2026-12-01 16:00:00']);
        $this->schedule()->callAction('assignShift', data: $assignment + ['date' => '2026-12-10', 'end_date' => '2026-12-10'])
            ->assertHasActionErrors(['template_id']);
        $this->schedule()->callAction('deleteTemplate', arguments: ['template' => $replacement->id])->assertHasNoActionErrors();
        $this->assertDatabaseMissing('workforce_templates', ['id' => $replacement->id]);
    }

    public function test_admin_calendar_shows_overlapping_staff_and_can_move_a_shift(): void
    {
        $branch = Branch::factory()->create(['timezone' => 'Asia/Bangkok']);
        $otherBranch = Branch::factory()->create();
        $first = User::factory()->staff($branch)->create(['name' => 'Nhân viên ca đêm A']);
        $second = User::factory()->staff($branch)->create(['name' => 'Nhân viên ca đêm B']);
        $admin = User::factory()->branchAdmin($branch)->create();
        $this->travelTo(now()->parse('2026-11-23 03:00 UTC'));
        $this->actingAs($admin);
        $schedule = $this->schedule();
        $schedule->callAction('createTemplate', data: [
            'name' => 'Ca đêm', 'starts_at' => '23:00', 'ends_at' => '07:00',
            'break_minutes' => 0, 'paid_break' => false, 'early_minutes' => 15, 'grace_minutes' => 5,
        ])->assertHasNoActionErrors();
        $template = DB::table('workforce_templates')->sole();
        foreach ([$first->id, $second->id] as $id) {
            $schedule->callAction('assignShift', data: [
                'user_id' => $id, 'template_id' => $template->id,
                'date' => '2026-11-24', 'end_date' => $id === $first->id ? '2026-11-25' : '2026-11-24',
            ])->assertHasNoActionErrors();
        }
        $schedule->assertSee('Nhân viên ca đêm A')->assertSee('Nhân viên ca đêm B')->assertSee('23:00–07:00');
        $shift = DB::table('workforce_shifts')->where('user_id', $first->id)->orderBy('starts_at')->first();
        $schedule->callAction('publishShift', arguments: ['shift' => $shift->id])->assertHasNoActionErrors();
        $schedule->call('reschedule', $shift->id, '2026-11-25');
        $this->assertDatabaseHas('workforce_shifts', ['id' => $shift->id, 'starts_at' => '2026-11-24 16:00:00']);
        $schedule->callAction('moveShift', arguments: ['shift' => $shift->id], data: ['date' => '2026-11-26'])->assertHasNoActionErrors();
        $this->assertDatabaseHas('workforce_shifts', ['id' => $shift->id, 'starts_at' => '2026-11-26 16:00:00', 'ends_at' => '2026-11-27 00:00:00']);
        $this->assertDatabaseCount('workforce_shifts', 3);
        $this->assertDatabaseHas('audit_logs', ['branch_id' => $branch->id, 'action' => 'workforce.shift_moved']);
        $schedule->call('navigateMonth', 'next')->assertSee('Tháng 12/2026')->assertDontSee('Nhân viên ca đêm A');
        $secondShift = DB::table('workforce_shifts')->where('user_id', $second->id)->sole();
        $this->actingAs($first)->get(route('staff.attendance'))->assertOk()->assertDontSee('Nhân viên ca đêm B');
        $this->actingAs($admin);
        $this->schedule()->callAction('publishShift', arguments: ['shift' => $secondShift->id])->assertHasNoActionErrors();
        $this->actingAs($first)->get(route('staff.attendance', ['day' => '2026-11-24']))
            ->assertOk()->assertSee('Nhân viên ca đêm B')->assertDontSee('Đổi ca với đồng nghiệp');
        $this->get(route('staff.attendance'))->assertOk()->assertSee('Ca tiếp theo')->assertSee('Nhân viên ca đêm B')
            ->assertDontSee($secondShift->swap_code);
        $csv = $this->get(route('staff.attendance', ['export' => 'csv']))->assertOk()->streamedContent();
        $this->assertStringNotContainsString('Nhân viên ca đêm B', $csv);
        $this->actingAs(User::factory()->staff($otherBranch)->create());
        $this->get(route('staff.attendance'))->assertOk()->assertDontSee('Nhân viên ca đêm B');
        $this->actingAs(User::factory()->branchAdmin($otherBranch)->create());
        $this->schedule()->call('reschedule', $shift->id, '2026-11-27')->assertNotFound();
    }

    public function test_admin_reviews_leave_and_can_publish_a_replacement_on_the_same_hours(): void
    {
        $branch = Branch::factory()->create(['timezone' => 'Asia/Bangkok']);
        $otherBranch = Branch::factory()->create();
        $admin = User::factory()->branchAdmin($branch)->create();
        $staff = User::factory()->staff($branch)->create();
        $replacement = User::factory()->staff($branch)->create();
        $outsider = User::factory()->staff($otherBranch)->create();
        $this->travelTo(now()->parse('2026-11-23 03:00 UTC'));

        $this->actingAs($admin);
        $schedule = $this->schedule();
        $schedule->callAction('createTemplate', data: [
            'name' => 'Ca sáng', 'starts_at' => '08:00', 'ends_at' => '12:00',
            'break_minutes' => 0, 'paid_break' => false, 'early_minutes' => 15, 'grace_minutes' => 5,
        ])->assertHasNoActionErrors();
        $template = DB::table('workforce_templates')->sole();
        $schedule->callAction('assignShift', data: [
            'user_id' => $staff->id, 'template_id' => $template->id,
            'date' => '2026-11-24', 'end_date' => '2026-11-24',
        ])->assertHasNoActionErrors();
        $shift = DB::table('workforce_shifts')->sole();
        $schedule->callAction('publishShift', arguments: ['shift' => $shift->id])->assertHasNoActionErrors();

        $this->actingAs($staff)->post($this->url($branch, 'request'), [
            'shift_id' => $shift->id, 'kind' => 'leave', 'reason' => 'Có việc gia đình.',
        ])->assertSessionHasNoErrors();
        $request = DB::table('workforce_requests')->sole();
        $arguments = ['request' => $request->id, 'employee' => $staff->id];
        $this->actingAs(User::factory()->branchAdmin($otherBranch)->create());
        $this->schedule()->assertDontSee('Có việc gia đình.')
            ->callAction('approveLeave', arguments: $arguments)->assertNotFound();

        $this->actingAs($admin);
        $schedule = $this->schedule()->assertSee('Xin nghỉ · Chờ duyệt')->assertSee('Có việc gia đình.');
        $schedule->callAction('approveLeave', arguments: $arguments, data: ['replacement_id' => $outsider->id]);
        $this->assertDatabaseHas('workforce_requests', ['id' => $request->id, 'reviewer_id' => null]);
        $this->schedule()->callAction('approveLeave', arguments: $arguments, data: ['replacement_id' => $replacement->id])
            ->assertHasNoActionErrors()->assertSee('Nghỉ đã duyệt')->assertDontSee('Có việc gia đình.');

        $this->assertDatabaseHas('workforce_requests', ['id' => $request->id, 'reviewer_id' => $admin->id, 'approved' => true]);
        $this->assertDatabaseHas('workforce_shifts', [
            'user_id' => $replacement->id, 'branch_id' => $branch->id, 'template_id' => $template->id,
            'starts_at' => $shift->starts_at, 'ends_at' => $shift->ends_at, 'published_at' => now(),
        ]);
        $this->assertDatabaseHas('workforce_shifts', ['id' => $shift->id, 'user_id' => $staff->id]);
    }

    private function schedule(): Testable
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        return Livewire::test(WorkforceSchedule::class);
    }

    private function url(Branch $branch, string $action): string
    {
        return route('staff.attendance.change', ['branch' => $branch->id, 'action' => $action]);
    }
}
