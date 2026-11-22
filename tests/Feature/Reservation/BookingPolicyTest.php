<?php

declare(strict_types=1);

namespace Tests\Feature\Reservation;

use App\Data\StayPeriod;
use App\Enums\Payment\PaymentMethod;
use App\Enums\Reservation\ReservationStatus;
use App\Exceptions\Domain\InvalidStayDates;
use App\Filament\Pages\BookingRules;
use App\Models\User;
use App\Services\Reservation\BookingPolicyService;
use App\Services\Reservation\ReservationService;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Concerns\BuildsCampeFixtures;
use Tests\Concerns\SendsSandboxWebhooks;
use Tests\TestCase;

final class BookingPolicyTest extends TestCase
{
    use BuildsCampeFixtures;
    use RefreshDatabase;
    use SendsSandboxWebhooks;

    public function test_global_and_branch_rules_preserve_false_and_reject_locked_overrides(): void
    {
        $branch = $this->branch();
        $admin = User::factory()->superAdmin()->create();
        $manager = User::factory()->branchAdmin($branch)->create();
        $service = app(BookingPolicyService::class);
        $service->save($admin, null, ['min_nights' => 2], ['min_nights'], 1);
        $service->save($manager, $branch->id, ['same_day' => false, 'advance_hours' => 0], [], 2);

        $effective = $service->effective($branch->refresh());
        $this->assertSame(2, $effective['rules']['min_nights']);
        $this->assertFalse($effective['rules']['same_day']);
        $this->assertSame(0, $effective['rules']['advance_hours']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'booking_policy.updated', 'branch_id' => $branch->id]);

        $this->expectException(AuthorizationException::class);
        $service->save($manager, $branch->id, ['min_nights' => 1], [], 3);
    }

    public function test_branch_admin_cannot_update_another_branch(): void
    {
        $manager = User::factory()->branchAdmin($this->branch())->create();

        $this->expectException(AuthorizationException::class);
        app(BookingPolicyService::class)->save($manager, $this->branch()->id, ['min_nights' => 2], [], 1);
    }

    public function test_filament_persists_global_settings_and_staff_cannot_edit(): void
    {
        $this->actingAs(User::factory()->superAdmin()->create());
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->get(BookingRules::getUrl())->assertOk();
        Livewire::test(BookingRules::class)
            ->set('data.enabled.min_nights', true)
            ->set('data.rules.min_nights', 2)
            ->call('save')->assertHasNoErrors();

        $branch = $this->branch();
        $service = app(BookingPolicyService::class);
        $this->assertSame(2, $service->effective($branch)['rules']['min_nights']);

        $this->expectException(AuthorizationException::class);
        $service->save(User::factory()->staff($branch)->create(), $branch->id, ['min_nights' => 1], [], 2);
    }

    public function test_booking_enforces_minimum_stay_on_the_server(): void
    {
        $type = $this->accommodationType();
        app(BookingPolicyService::class)->save(User::factory()->superAdmin()->create(), null, ['min_nights' => 2], [], 1);

        $this->expectException(InvalidStayDates::class);
        $this->book($type, $this->stay(2, 1));
    }

    public function test_nightly_precedence_and_deposit_snapshot_survive_policy_changes(): void
    {
        $branch = $this->branch();
        $type = $this->accommodationType($branch);
        $admin = User::factory()->superAdmin()->create();
        $service = app(BookingPolicyService::class);
        $start = $branch->today()->next(5);
        $period = StayPeriod::fromDates($start, $start->addDays(3), $branch->today());

        $type->rates()->create([
            'name' => 'Cuối tuần', 'starts_on' => $start, 'ends_on' => $start->addDays(3),
            'nightly_price' => '1400000', 'uses_policy_weekend' => true, 'priority' => 50,
        ]);
        $type->rates()->create([
            'name' => 'Ngày lễ', 'starts_on' => $start->addDay(), 'ends_on' => $start->addDay(),
            'nightly_price' => '1900000', 'priority' => 1,
        ]);
        $service->save($admin, null, ['weekend_days' => [5, 6], 'deposit_percent' => 30, 'hold_minutes' => 25], [], 1);
        $reservation = $this->book($type, $period, method: PaymentMethod::Online);
        $snapshot = $reservation->booking_policy_snapshot;

        $this->assertSame(3, $snapshot['nights']);
        $this->assertSame(['1400000.00', '1900000.00', '1000000.00'], array_column($snapshot['nightly_prices'], 'unit_price'));
        $this->assertSame('4300000.00', $reservation->total);
        $this->assertSame('1290000.00', $snapshot['deposit']);
        $this->assertSame('1290000.00', $reservation->payments()->sole()->amount);

        $service->save($admin, null, ['weekend_days' => [0], 'deposit_percent' => 70], [], 2);
        $this->assertSame($snapshot, $reservation->refresh()->booking_policy_snapshot);
        $this->assertSame('1290000.00', $reservation->payments()->sole()->amount);

        $initial = $reservation->payments()->sole();
        $this->sandboxWebhook($initial, 'payment.failed')->assertOk();
        $retry = app(ReservationService::class)->retryPayment($reservation->user, $reservation, PaymentMethod::Online);
        $this->assertSame('1290000.00', $retry->amount);
        $this->sandboxWebhook($retry)->assertOk();
        $this->assertSame(ReservationStatus::Confirmed, $reservation->refresh()->status);
    }

    public function test_cancellation_estimate_uses_committed_cutoff_and_actual_amount_paid(): void
    {
        $type = $this->accommodationType();
        $admin = User::factory()->superAdmin()->create();
        $policies = app(BookingPolicyService::class);
        $policies->save($admin, null, [
            'check_in_time' => '14:00',
            'cancellation_free_hours' => 48,
            'cancellation_percent' => 20,
            'deposit_percent' => 30,
        ], [], 1);

        $reservation = $this->book($type, $this->stay(3, 1), method: PaymentMethod::Online);
        $this->sandboxWebhook($reservation->payments()->sole())->assertOk();
        $this->assertSame('300000.00', $policies->cancellationEstimate($reservation)['suggested_refund']);
        $policies->save($admin, null, ['cancellation_free_hours' => 0, 'cancellation_percent' => 0], [], 2);

        $this->travel(3)->days();
        $estimate = $policies->cancellationEstimate($reservation);
        $this->assertSame(['fee' => '200000.00', 'paid' => '300000.00', 'suggested_refund' => '100000.00'], $estimate);
        app(ReservationService::class)->cancel($reservation, $admin, 'Khách yêu cầu');
        $this->assertDatabaseHas('audit_logs', ['action' => 'reservation.cancellation_estimated', 'auditable_id' => $reservation->id]);
        $this->assertDatabaseCount('refunds', 0);
    }
}
