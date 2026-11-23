<?php

declare(strict_types=1);

namespace Tests\Feature\Staff;

use App\Models\Branch;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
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

        $this->actingAs($admin)->post($this->url($branch, 'template'), [
            'name' => 'Ca đêm', 'starts_at' => '23:00', 'ends_at' => '07:00',
            'break_minutes' => 30, 'paid_break' => false, 'early_minutes' => 15, 'grace_minutes' => 5,
        ])->assertSessionHasNoErrors()->assertRedirect();
        $template = DB::table('workforce_templates')->sole();
        $assignment = ['user_id' => $staff->id, 'template_id' => $template->id, 'date' => '2026-11-23'];
        $this->post($this->url($branch, 'assign'), $assignment)->assertSessionHasNoErrors();
        $this->postJson($this->url($branch, 'assign'), $assignment)->assertUnprocessable()->assertJsonValidationErrors('date');
        $shift = DB::table('workforce_shifts')->sole();
        $this->assertSame('2026-11-24 00:00:00', $shift->ends_at);

        $this->actingAs($staff)->get(route('staff.attendance'))->assertOk()->assertDontSee('Ca đêm');
        $this->actingAs($admin)->post($this->url($branch, 'publish'), ['shift_id' => $shift->id])->assertSessionHasNoErrors();
        $token = $this->postJson($this->url($branch, 'qr'), ['purpose' => 'in'])->assertOk()->json('token');
        $proof = ['shift_id' => $shift->id, 'purpose' => 'in', 'token' => $token, 'latitude' => 11.95, 'longitude' => 108.45, 'accuracy' => 10];
        $this->actingAs($other)->postJson($this->url($branch, 'punch'), $proof + ['user_id' => $staff->id])->assertNotFound();
        $this->actingAs($staff)->get(route('staff.attendance'))->assertOk()->assertSee('Ca đêm');
        $this->postJson($this->url($branch, 'punch'), array_replace($proof, ['accuracy' => 150]))->assertJsonValidationErrors('location');
        $this->postJson($this->url($branch, 'punch'), array_replace($proof, ['latitude' => 12]))->assertJsonValidationErrors('location');
        $this->travel(61)->seconds();
        $this->postJson($this->url($branch, 'punch'), $proof)->assertJsonValidationErrors('token');
        $proof['token'] = $this->actingAs($admin)->postJson($this->url($branch, 'qr'), ['purpose' => 'in'])->assertOk()->json('token');
        $this->actingAs($staff)->post($this->url($branch, 'punch'), $proof)->assertSessionHasNoErrors()->assertRedirect();
        $this->postJson($this->url($branch, 'punch'), $proof)->assertUnprocessable();
        $this->travelTo(now()->parse('2026-11-24 00:12 UTC'));
        $proof['purpose'] = 'out';
        $proof['token'] = $this->actingAs($admin)->postJson($this->url($branch, 'qr'), ['purpose' => 'out'])->assertOk()->json('token');
        $this->actingAs($staff)->post($this->url($branch, 'punch'), $proof)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('workforce_attendance', ['shift_id' => $shift->id, 'clock_out_at' => '2026-11-24 00:12:00']);
        $this->get(route('staff.attendance'))->assertOk()->assertSee('12 phút sau ca');
        $overtime = ['shift_id' => $shift->id, 'kind' => 'overtime', 'reason' => 'Hoàn tất bàn giao.', 'overtime_minutes' => 10];
        $this->postJson($this->url($branch, 'request'), array_replace($overtime, ['overtime_minutes' => 13]))
            ->assertJsonValidationErrors('overtime_minutes');
        $this->post($this->url($branch, 'request'), $overtime)->assertSessionHasNoErrors();
        $this->actingAs($admin)->post($this->url($branch, 'review'), [
            'request_id' => DB::table('workforce_requests')->sole()->id, 'approved' => true,
        ])->assertSessionHasNoErrors();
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
        $this->actingAs($admin)->post($this->url($branch, 'review'), $review)->assertSessionHasNoErrors();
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
        $this->postJson($this->url($branch, 'template'), [])->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->actingAs($staff)->postJson($this->url($branch, 'qr'), ['purpose' => 'in'])->assertForbidden();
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
        $this->actingAs($admin)->post($this->url($branch, 'template'), [
            'name' => 'Ca sáng', 'starts_at' => '07:00', 'ends_at' => '15:00',
            'break_minutes' => 0, 'paid_break' => false, 'early_minutes' => 15, 'grace_minutes' => 5,
        ])->assertSessionHasNoErrors();
        foreach ([$sender->id => '2026-11-24', $receiver->id => '2026-11-25'] as $userId => $date) {
            $this->post($this->url($branch, 'assign'), [
                'user_id' => $userId, 'template_id' => DB::table('workforce_templates')->sole()->id, 'date' => $date,
            ])->assertSessionHasNoErrors();
            $this->post($this->url($branch, 'publish'), [
                'shift_id' => DB::table('workforce_shifts')->where('user_id', $userId)->sole()->id,
            ])->assertSessionHasNoErrors();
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

    private function url(Branch $branch, string $action): string
    {
        return route('staff.attendance.change', ['branch' => $branch->id, 'action' => $action]);
    }
}
