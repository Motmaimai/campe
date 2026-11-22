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
use App\Services\Reporting\OperationsDashboard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsCampeFixtures;
use Tests\TestCase;

final class OperationsDashboardTest extends TestCase
{
    use BuildsCampeFixtures;
    use RefreshDatabase;

    public function test_live_and_period_metrics_use_branch_and_cash_scope(): void
    {
        $branch = $this->branch(['name' => 'Campe trong phạm vi']);
        $other = $this->branch(['name' => 'Campe ngoài phạm vi']);
        $admin = User::factory()->branchAdmin($branch)->create();
        $type = $this->accommodationType($branch, units: 4, price: '1000000.00');
        $stay = $this->book($type, $this->stay(0, 1));
        $stay->forceFill(['status' => ReservationStatus::CheckedIn])->save();
        $stay->units()->attach($type->units()->firstOrFail());
        app(PaymentService::class)->recordOfflinePayment($admin, $stay->payments()->sole());
        app(RefundService::class)->refund($admin, $stay->payments()->sole(), '100000', 'Đối soát');
        $order = Order::factory()->create([
            'branch_id' => $branch->id, 'status' => OrderStatus::Completed, 'completed_at' => now(),
            'payment_method' => PaymentMethod::ChargeToStay, 'reservation_id' => $stay->id,
        ]);
        $order->items()->forceCreate([
            'product_name' => 'Bạc xỉu', 'variant_name' => 'Vừa', 'sku' => 'BX-V',
            'quantity' => 2, 'unit_price' => '45000', 'line_total' => '90000',
        ]);
        Order::factory()->create(['branch_id' => $other->id, 'status' => OrderStatus::Pending]);
        Order::factory()->create(['branch_id' => $branch->id, 'status' => OrderStatus::Pending]);

        $data = app(OperationsDashboard::class)->read($admin, DateRange::lastDays(1), null);
        $this->assertSame('900000.00', $data['net']->toDecimal());
        $this->assertSame('900000.00', $data['cashTrend']->sole()['net']->toDecimal());
        $this->assertSame(1, $data['ordersOpen']);
        $this->assertSame(1, $data['occupied']);
        $this->assertSame(4, $data['units']);
        $this->assertSame(1, $data['roomNights']);
        $this->assertSame($stay->code, $data['assigned']->sole()->code);
        $this->assertSame('Bạc xỉu', $data['products']->sole()->product_name);
        $this->assertSame(2, (int) $data['products']->sole()->units);
        $this->assertSame($branch->id, $data['branches']->sole()['branch']->id);

        $this->actingAs($admin)->get('/admin')
            ->assertOk()->assertSeeText('Ưu tiên xử lý')->assertSeeText('900.000 ₫')
            ->assertSeeText('Bạc xỉu')->assertDontSeeText('Campe ngoài phạm vi');
        $this->get('/admin?branch='.$other->id)->assertForbidden();
        $this->actingAs(User::factory()->superAdmin()->create())->get('/admin')
            ->assertOk()->assertSeeText('Campe ngoài phạm vi');
    }
}
