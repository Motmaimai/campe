<?php

declare(strict_types=1);

namespace Tests\Feature\Authorization;

use App\Enums\Order\OrderStatus;
use App\Enums\Payment\PaymentMethod;
use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Resources\Orders\Pages\ViewOrder;
use App\Filament\Resources\Reservations\ReservationResource;
use App\Models\Order;
use App\Models\Reservation;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

final class AdminDetailPagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_branch_admin_can_read_both_dashboards_and_their_linked_records(): void
    {
        $reservation = Reservation::factory()->create(['special_requests' => 'Chuẩn bị thêm chăn']);
        $order = Order::factory()->create([
            'branch_id' => $reservation->branch_id,
            'reservation_id' => $reservation->id,
            'payment_method' => PaymentMethod::ChargeToStay,
        ]);
        $item = $order->items()->forceCreate([
            'product_name' => 'Cà phê sữa đá',
            'variant_name' => 'Ly vừa',
            'sku' => 'TEST-COFFEE',
            'quantity' => 2,
            'unit_price' => '45000.00',
            'line_total' => '90000.00',
            'note' => 'Ít đá',
        ]);
        $item->modifiers()->forceCreate(['group_name' => 'Tùy chọn', 'option_name' => 'Thêm sữa', 'price_delta' => '5000.00']);

        $this->actingAs(User::factory()->branchAdmin($reservation->branch)->create());

        $this->get(ReservationResource::getUrl('view', ['record' => $reservation], panel: 'admin'))
            ->assertOk()
            ->assertSeeText('Tổng lưu trú')
            ->assertSeeText('Chuẩn bị thêm chăn')
            ->assertSeeText('2.090.000')
            ->assertSeeText($order->code);

        $this->get(OrderResource::getUrl('view', ['record' => $order], panel: 'admin'))
            ->assertOk()
            ->assertSeeText('Món đã đặt')
            ->assertSeeText('Cà phê sữa đá')
            ->assertSeeText('Ly vừa')
            ->assertSeeText('Thêm sữa')
            ->assertSeeText('Ít đá')
            ->assertSeeText('Ghi vào lưu trú')
            ->assertSeeText($reservation->code);
    }

    public function test_grouped_reject_action_validates_reason_and_refreshes_order_status(): void
    {
        $order = Order::factory()->create();
        $this->actingAs(User::factory()->branchAdmin($order->branch)->create());
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::test(ViewOrder::class, ['record' => $order->getRouteKey()])
            ->assertActionVisible('reject')
            ->callAction('reject', data: ['reason' => ''])
            ->assertHasActionErrors(['reason' => 'required'])
            ->setActionData(['reason' => 'Món đã hết'])
            ->callMountedAction()
            ->assertHasNoActionErrors()
            ->assertActionHidden('reject')
            ->assertSee('Món đã hết');

        $this->assertSame(OrderStatus::Rejected, $order->refresh()->status);
    }

    public function test_admin_detail_pages_reject_records_outside_the_branch(): void
    {
        $accessible = Reservation::factory()->create();
        $other = Reservation::factory()->create();
        $order = Order::factory()->create(['branch_id' => $other->branch_id]);

        $this->actingAs(User::factory()->branchAdmin($accessible->branch)->create());

        $this->get(ReservationResource::getUrl('view', ['record' => $other], panel: 'admin'))->assertNotFound();
        $this->get(OrderResource::getUrl('view', ['record' => $order], panel: 'admin'))->assertNotFound();
    }
}
