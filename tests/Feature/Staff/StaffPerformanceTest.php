<?php

declare(strict_types=1);

namespace Tests\Feature\Staff;

use App\Enums\Order\OrderChannel;
use App\Enums\Order\OrderStatus;
use App\Enums\Reservation\ReservationStatus;
use App\Enums\Staff\CommissionSource;
use App\Enums\Staff\CommissionStatus;
use App\Enums\Staff\KpiGrade;
use App\Enums\Staff\KpiScorecardStatus;
use App\Enums\Staff\ReferralChannel;
use App\Exceptions\Domain\DomainException;
use App\Exceptions\Domain\InvalidStateTransition;
use App\Filament\Pages\StaffKpi;
use App\Filament\Resources\Commissions\Pages\ListCommissions;
use App\Livewire\Booking\StayCheckout;
use App\Livewire\Staff\StaffPerformance;
use App\Models\Commission;
use App\Models\KpiScorecard;
use App\Models\Order;
use App\Models\Reservation;
use App\Models\User;
use App\Services\Performance\KpiService;
use App\Services\Performance\ReferralService;
use App\Services\Performance\StaffIncentivePolicyService;
use App\Services\Reservation\ReservationService;
use App\Support\Money;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Concerns\BuildsCampeFixtures;
use Tests\TestCase;

final class StaffPerformanceTest extends TestCase
{
    use BuildsCampeFixtures;
    use RefreshDatabase;

    private function referrals(): ReferralService
    {
        return app(ReferralService::class);
    }

    private function kpi(): KpiService
    {
        return app(KpiService::class);
    }

    public function test_booking_through_a_staff_link_earns_a_pending_commission_at_the_branch_rate(): void
    {
        $branch = $this->branch();
        $type = $this->accommodationType($branch, units: 2, price: '800000.00');
        $staff = User::factory()->staff($branch)->create();
        $link = $this->referrals()->createLink($staff, $branch, ReferralChannel::TikTok, 'Video glamping');

        $this->get(route('referral.visit', strtolower($link->code)))
            ->assertRedirect(route('branches.rooms', $branch))
            ->assertSessionHas(ReferralService::SESSION_KEY, $link->code);
        $this->assertSame(1, $link->fresh()->clicks);

        $this->actingAs($customer = User::factory()->create(['phone' => '0912345678']));
        $today = now('Asia/Ho_Chi_Minh')->startOfDay();
        Livewire::test(StayCheckout::class, ['branch' => $branch, 'params' => [
            'type' => $type->id, 'check_in' => $today->copy()->addDays(10)->toDateString(),
            'check_out' => $today->copy()->addDays(12)->toDateString(), 'guests' => 2, 'quantity' => 1,
        ]])
            ->assertSet('referralCode', $link->code)
            ->assertSee('Mã hợp lệ')
            ->set('paymentMethod', 'pay_at_branch')
            ->call('confirm');

        $commission = Commission::query()->sole();
        $this->assertSame($staff->id, $commission->user_id);
        $this->assertSame(CommissionSource::Link, $commission->source);
        $this->assertSame(ReferralChannel::TikTok, $commission->channel);
        $this->assertSame(CommissionStatus::Pending, $commission->status);
        $this->assertSame('1600000.00', (string) $commission->base_amount);
        $this->assertSame('80000.00', (string) $commission->amount);
        $this->assertNull(session(ReferralService::SESSION_KEY));

        // Cancelling the booking voids the commission (via ActivityOccurred).
        app(ReservationService::class)->cancel(Reservation::query()->sole(), $customer);
        $this->assertSame(CommissionStatus::Rejected, $commission->fresh()->status);
    }

    public function test_links_never_credit_the_staff_members_own_booking_or_another_branch(): void
    {
        $branch = $this->branch();
        $other = $this->branch();
        $staff = User::factory()->staff($branch)->create();
        $link = $this->referrals()->createLink($staff, $branch, ReferralChannel::Facebook, null);

        $own = Reservation::factory()->create(['accommodation_type_id' => $this->accommodationType($branch)->id, 'user_id' => $staff->id]);
        $foreign = Reservation::factory()->create(['accommodation_type_id' => $this->accommodationType($other)->id]);
        $sameEmail = Reservation::factory()->create(['accommodation_type_id' => $this->accommodationType($branch)->id, 'guest_email' => strtoupper($staff->email)]);

        $this->assertNull($this->referrals()->attributeBooking($own, $link->code));
        $this->assertNull($this->referrals()->attributeBooking($foreign, $link->code));
        $this->assertNull($this->referrals()->attributeBooking($sameEmail, $link->code));
        $this->assertNull($this->referrals()->attributeBooking($foreign, 'NOPE'));
        $this->assertSame(0, Commission::query()->count());

        $this->referrals()->archiveLink($staff, $link);
        $fine = Reservation::factory()->create(['accommodation_type_id' => $this->accommodationType($branch)->id]);
        $this->assertNull($this->referrals()->attributeBooking($fine, $link->code), 'archived links no longer credit');
        $this->get(route('referral.visit', $link->code))->assertRedirect(route('home'));
    }

    public function test_claims_need_a_recent_booking_of_the_branch_and_one_earner_per_booking(): void
    {
        $branch = $this->branch();
        $type = $this->accommodationType($branch);
        [$staff, $colleague] = [User::factory()->staff($branch)->create(), User::factory()->staff($branch)->create()];
        $reservation = Reservation::factory()->create(['accommodation_type_id' => $type->id]);
        $old = Reservation::factory()->create(['accommodation_type_id' => $type->id, 'created_at' => now()->subDays(45)]);

        $commission = $this->referrals()->claim($staff, $branch, strtolower($reservation->code), ReferralChannel::Zalo, 'Khách nhắn Zalo cá nhân ngày 10/12.');
        $this->assertSame(CommissionSource::Claim, $commission->source);
        $this->assertSame('100000.00', (string) $commission->amount);

        $this->assertDomainError(fn () => $this->referrals()->claim($colleague, $branch, $reservation->code, ReferralChannel::Zalo, 'Tôi cũng tư vấn khách này.'), 'đã được ghi nhận');
        $this->assertDomainError(fn () => $this->referrals()->claim($colleague, $branch, $old->code, ReferralChannel::Zalo, 'Khách cũ quay lại.'), '30 ngày');

        $outsider = User::factory()->staff($this->branch())->create();
        $this->expectException(AuthorizationException::class);
        $this->referrals()->claim($outsider, $branch, $reservation->code, ReferralChannel::Zalo, 'Không thuộc chi nhánh.');
    }

    public function test_manager_approves_only_after_check_out_then_pays_and_cannot_decide_own_or_other_branch(): void
    {
        $branch = $this->branch();
        $manager = User::factory()->branchAdmin($branch)->create();
        $otherManager = User::factory()->branchAdmin($this->branch())->create();
        $staff = User::factory()->staff($branch)->create();
        $reservation = Reservation::factory()->create(['accommodation_type_id' => $this->accommodationType($branch)->id, 'total' => '1234567.00']);
        $commission = $this->referrals()->assign($manager, $reservation, $staff, ReferralChannel::Direct, 'Khách gọi điện sau khi xem TikTok của bạn.');
        $this->assertSame('61728.00', (string) $commission->amount, '5% rounded half up to whole đồng');

        $this->assertDomainError(fn () => $this->referrals()->approve($manager, $commission), 'trả phòng');
        $this->assertThrows(fn () => $this->referrals()->approve($otherManager, $commission), AuthorizationException::class);
        $this->assertThrows(fn () => $this->referrals()->approve($staff, $commission), AuthorizationException::class);

        $reservation->forceFill(['status' => ReservationStatus::CheckedOut])->save();
        $this->referrals()->approve($manager, $commission, 'Đối chiếu tin nhắn OK');
        $this->assertSame(CommissionStatus::Approved, $commission->fresh()->status);
        $this->assertThrows(fn () => $this->referrals()->approve($manager, $commission->fresh()), InvalidStateTransition::class);

        $this->referrals()->markPaid($manager, $commission->fresh(), 'Lương 12/2026');
        $paid = $commission->fresh();
        $this->assertSame(CommissionStatus::Paid, $paid->status);
        $this->assertSame('Lương 12/2026', $paid->payout_reference);
        $this->assertSame(['pending' => '0', 'approved' => '0', 'paid' => '61.728 ₫'], array_map(
            fn (Money $m) => $m->isZero() ? '0' : $m->format(),
            array_intersect_key($this->referrals()->summary($staff, $branch), array_flip(['pending', 'approved', 'paid'])),
        ));
        $this->assertDatabaseHas('audit_logs', ['action' => 'commission.paid', 'user_id' => $manager->id]);

        // A manager earning commission cannot approve their own.
        $own = $this->referrals()->claim($manager, $branch, Reservation::factory()->create(['accommodation_type_id' => $this->accommodationType($branch)->id])->code, ReferralChannel::Facebook, 'Bài đăng fanpage của tôi.');
        $this->assertThrows(fn () => $this->referrals()->reject($manager, $own, 'Không'), AuthorizationException::class);
    }

    public function test_kpi_scores_attendance_service_sales_rating_and_reviews_and_freezes_when_finalized(): void
    {
        $branch = $this->branch();
        $manager = User::factory()->branchAdmin($branch)->create();
        $staff = User::factory()->staff($branch)->create();
        $this->travelTo(now()->parse('2026-11-20 05:00 UTC'));

        // 4 shifts in November: 3 attended (one late), 1 missed.
        $template = DB::table('workforce_templates')->insertGetId([
            'branch_id' => $branch->id, 'name' => 'Ca sáng', 'starts_at' => '08:00', 'ends_at' => '16:00',
            'break_minutes' => 30, 'paid_break' => false, 'early_minutes' => 15, 'grace_minutes' => 5, 'created_at' => now(), 'updated_at' => now(),
        ]);
        foreach (['2026-11-02 01:00', '2026-11-03 01:00', '2026-11-04 01:00', '2026-11-05 01:00'] as $i => $start) {
            $shift = DB::table('workforce_shifts')->insertGetId([
                'swap_code' => 'SW'.$i, 'branch_id' => $branch->id, 'user_id' => $staff->id, 'template_id' => $template,
                'starts_at' => $start, 'ends_at' => now()->parse($start)->addHours(8), 'published_at' => now(), 'created_at' => now(), 'updated_at' => now(),
            ]);
            if ($i < 3) {
                DB::table('workforce_attendance')->insert([
                    'shift_id' => $shift, 'clock_in_at' => now()->parse($start)->addMinutes($i === 2 ? 20 : 0), 'clock_out_at' => now()->parse($start)->addHours(8),
                    'method' => 'gps', 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }
        // 6 stays handled of a 30 target → 20 points.
        Reservation::factory()->count(3)->create(['accommodation_type_id' => $this->accommodationType($branch)->id, 'checked_in_by' => $staff->id, 'checked_in_at' => '2026-11-10 03:00:00', 'checked_out_by' => $staff->id, 'checked_out_at' => '2026-11-12 03:00:00']);
        // POS 4,000,000 of 20,000,000 target → 20 points; a cancelled sale does not count.
        Order::factory()->create(['branch_id' => $branch->id, 'created_by' => $staff->id, 'channel' => OrderChannel::Pos, 'status' => OrderStatus::Completed, 'total' => '4000000.00', 'created_at' => '2026-11-15 03:00:00']);
        Order::factory()->create(['branch_id' => $branch->id, 'created_by' => $staff->id, 'channel' => OrderChannel::Pos, 'status' => OrderStatus::Cancelled, 'total' => '9000000.00', 'created_at' => '2026-11-15 04:00:00']);

        $card = $this->kpi()->scorecard($staff, $branch, $staff, '2026-11');
        $this->assertSame(KpiScorecardStatus::Draft, $card['status']);
        // attendance: 70×3/4 + 30×2/3 = 72.5
        $this->assertSame(72.5, $card['metrics']['attendance']['score']);
        $this->assertStringContainsString('Nhận 3/4 ca · trễ 1 lần', $card['metrics']['attendance']['detail']);
        $this->assertSame(20.0, $card['metrics']['service']['score']);
        $this->assertSame(20.0, $card['metrics']['sales']['score']);
        $this->assertNull($card['metrics']['manager']['score']);
        $this->assertNull($card['metrics']['guest']['score']);
        // (72.5×30 + 20×20 + 20×20) / 70 = 42.5
        $this->assertSame(42.5, $card['score']);
        $this->assertSame(KpiGrade::D, $card['grade']);

        $colleague = User::factory()->staff($branch)->create();
        $this->assertThrows(fn () => $this->kpi()->scorecard($colleague, $branch, $staff, '2026-11'), AuthorizationException::class);
        $this->assertThrows(fn () => $this->kpi()->rate(User::factory()->branchAdmin($this->branch())->create(), $branch, $staff, '2026-11', 5, null), AuthorizationException::class);
        $this->assertDomainError(fn () => $this->kpi()->finalize($manager, $branch, '2026-11'), 'tháng đã kết thúc');

        $this->kpi()->rate($manager, $branch, $staff, '2026-11', 5, 'Thân thiện, chủ động.');
        $this->assertSame(100.0, $this->kpi()->scorecard($staff, $branch, $staff, '2026-11')['metrics']['manager']['score']);

        $this->travelTo(now()->parse('2026-12-02 05:00 UTC'));
        $this->assertSame(2, $this->kpi()->finalize($manager, $branch, '2026-11')); // staff + colleague
        $frozen = KpiScorecard::query()->where('user_id', $staff->id)->sole();
        $this->assertSame(KpiScorecardStatus::Finalized, $frozen->status);
        $this->assertSame('55.30', (string) $frozen->score); // (72.5×30 + 20×20 + 20×20 + 100×20) / 90 = 55.28

        // Later facts do not change a finalized month; rating it again is refused.
        Order::factory()->create(['branch_id' => $branch->id, 'created_by' => $staff->id, 'channel' => OrderChannel::Pos, 'status' => OrderStatus::Completed, 'total' => '16000000.00', 'created_at' => '2026-11-28 03:00:00']);
        $this->assertSame(55.3, $this->kpi()->scorecard($staff, $branch, $staff, '2026-11')['score']);
        $this->assertDomainError(fn () => $this->kpi()->rate($manager, $branch, $staff, '2026-11', 1, null), 'đã chốt');
        $this->assertSame(0, $this->kpi()->finalize($manager, $branch, '2026-11'));
    }

    public function test_policy_weights_must_total_100_and_change_the_score(): void
    {
        $branch = $this->branch();
        $manager = User::factory()->branchAdmin($branch)->create();
        $policies = app(StaffIncentivePolicyService::class);
        $data = ['weights' => ['attendance' => 50, 'service' => 10, 'sales' => 10, 'manager' => 20, 'guest' => 5], 'service_target' => 10, 'sales_target' => 5000000, 'commission_enabled' => true, 'commission_rate' => '7.5', 'attribution_days' => 14];

        $this->assertDomainError(fn () => $policies->update($manager, $branch, $data), '100%');
        $data['weights']['guest'] = 10;
        $policies->update($manager, $branch, $data);
        $policy = $policies->effective($branch);
        $this->assertSame(50, $policy['weights']['attendance']);
        $this->assertSame('7.50', $policy['commission_rate']);
        $this->assertSame(14, $policy['attribution_days']);
        $this->assertThrows(fn () => $policies->update(User::factory()->staff($branch)->create(), $branch, $data), AuthorizationException::class);

        $policies->update($manager, $branch, ['commission_enabled' => false] + $data);
        $this->assertDomainError(fn () => $this->referrals()->createLink(User::factory()->staff($branch)->create(), $branch, ReferralChannel::Facebook, null), 'tạm dừng');
    }

    public function test_staff_page_shows_own_kpi_and_links_and_admin_screens_are_for_managers_only(): void
    {
        $branch = $this->branch();
        $staff = User::factory()->staff($branch)->create();
        $manager = User::factory()->branchAdmin($branch)->create();

        $this->actingAs($staff)->get(route('staff.performance'))->assertOk()
            ->assertSee('Hiệu suất &amp; hoa hồng', false)->assertSee('Chuyên cần &amp; đúng giờ', false)->assertSee('Tạm tính');
        Livewire::test(StaffPerformance::class)->set('tab', 'hoa-hong')
            ->set('linkChannel', 'zalo')->set('linkLabel', 'Nhóm Zalo khách quen')->call('createLink')->assertHasNoErrors()
            ->assertSee('Nhóm Zalo khách quen')->assertSee('/gioi-thieu/', false)
            ->set('claimCode', 'KHONGCO')->set('claimNote', 'Khách hỏi qua Messenger.')->call('claim')->assertHasErrors('claim');

        Filament::setCurrentPanel('admin');
        $this->actingAs($staff)->get(StaffKpi::getUrl())->assertForbidden();
        $this->actingAs($manager)->get(StaffKpi::getUrl())->assertOk();
        Livewire::test(StaffKpi::class)->assertSee($staff->name)->assertSee('Chuyên cần & đúng giờ')
            ->callAction('rate', data: ['rating' => '4', 'note' => 'Tốt'], arguments: ['employee' => $staff->id])->assertHasNoActionErrors();
        $this->assertSame(4, KpiScorecard::query()->sole()->manager_rating);

        $reservation = Reservation::factory()->create(['accommodation_type_id' => $this->accommodationType($branch)->id]);
        $commission = $this->referrals()->claim($staff, $branch, $reservation->code, ReferralChannel::Facebook, 'Bài đăng nhóm du lịch.');
        Livewire::test(ListCommissions::class)->assertCanSeeTableRecords([$commission]);
        $foreignManager = User::factory()->branchAdmin($this->branch())->create();
        $this->actingAs($foreignManager);
        Livewire::test(ListCommissions::class)->assertCanNotSeeTableRecords([$commission]);
    }

    private function assertDomainError(\Closure $operation, string $message): void
    {
        try {
            $operation();
        } catch (DomainException $e) {
            $this->assertStringContainsString($message, $e->getMessage());

            return;
        }
        $this->fail('Expected a domain error containing "'.$message.'".');
    }
}
