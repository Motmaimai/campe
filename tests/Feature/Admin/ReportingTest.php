<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Data\DateRange;
use App\Enums\Order\OrderStatus;
use App\Enums\Payment\PaymentMethod;
use App\Enums\Reservation\ReservationStatus;
use App\Models\Order;
use App\Models\User;
use App\Services\Payment\PaymentService;
use App\Services\Payment\RefundService;
use App\Services\Reporting\BranchReportingService;
use App\Services\Reporting\DashboardService;
use App\Services\Reservation\ReservationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsCampeFixtures;
use Tests\TestCase;

final class ReportingTest extends TestCase
{
    use BuildsCampeFixtures;
    use RefreshDatabase;

    public function test_gross_sales_and_recognized_revenue_follow_their_definitions_and_scope(): void
    {
        $branchA = $this->branch();
        $branchB = $this->branch();
        $super = User::factory()->superAdmin()->create();
        $adminA = User::factory()->branchAdmin($branchA)->create();

        // Branch A: confirmed stay 1,000,000 (paid at branch, recorded), cancelled stay (excluded), orders.
        $paidStay = $this->book($this->accommodationType($branchA, units: 3, price: '1000000.00'), $this->stay(5, 1));
        app(PaymentService::class)->recordOfflinePayment($adminA, $paidStay->payments()->sole());
        $cancelled = $this->book($this->accommodationType($branchA, price: '5000000.00'), $this->stay(5, 1));
        app(ReservationService::class)->cancel($cancelled, $adminA, 'test');
        Order::factory()->create(['branch_id' => $branchA->id, 'total' => '90000.00', 'status' => OrderStatus::Completed]);
        Order::factory()->create(['branch_id' => $branchA->id, 'total' => '70000.00', 'status' => OrderStatus::Rejected]);

        // Branch B: one confirmed stay, unpaid.
        $this->book($this->accommodationType($branchB, price: '2000000.00'), $this->stay(5, 1));

        // Partial refund on branch A's captured payment.
        app(RefundService::class)->refund($adminA, $paidStay->payments()->sole(), '100000', 'goodwill');

        $range = DateRange::lastDays(1);
        $service = app(DashboardService::class);

        $global = $service->summary($super, $range);
        $this->assertSame(2, $global['reservations']);
        $this->assertSame(1, $global['orders']);
        $this->assertSame('3090000.00', $global['gross_sales']->toDecimal());
        $this->assertSame('900000.00', $global['recognized_revenue']->toDecimal());

        $scoped = $service->summary($adminA, $range);
        $this->assertSame(1, $scoped['reservations']);
        $this->assertSame('1090000.00', $scoped['gross_sales']->toDecimal());
        $this->assertSame(1, $service->branchComparison($adminA, $range)->count());
        $this->assertSame(2, $service->branchComparison($super, $range)->count());

        $trend = $service->dailyTrend($super, $range);
        $this->assertSame([2], $trend['reservations']);
        $this->assertSame([1], $trend['orders']);
    }

    public function test_branch_today_counts_use_the_branch_business_date(): void
    {
        $branch = $this->branch();
        $type = $this->accommodationType($branch, units: 4);
        $this->book($type, $this->stay(0, 2), quantity: 1);
        $this->book($type, $this->stay(0, 1), quantity: 2, method: PaymentMethod::BankTransfer); // pending hold: not counted as occupied

        $today = app(BranchReportingService::class)->today($branch);

        $this->assertSame(1, $today['arrivals']);
        $this->assertSame(1, $today['occupied_units']);
        $this->assertSame(4, $today['sellable_units']);
        $this->assertSame(25, $today['occupancy_percent']);
        $this->assertSame(ReservationStatus::Confirmed, $branch->reservations()->where('quantity', 1)->first()->status);
    }
}
