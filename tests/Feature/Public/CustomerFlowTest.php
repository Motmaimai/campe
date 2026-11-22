<?php

declare(strict_types=1);

namespace Tests\Feature\Public;

use App\Enums\Order\OrderStatus;
use App\Enums\Payment\PaymentMethod;
use App\Enums\Payment\PaymentStatus;
use App\Enums\Reservation\ReservationStatus;
use App\Livewire\Booking\StayCheckout;
use App\Livewire\Ordering\MenuBoard;
use App\Livewire\Ordering\OrderCheckout;
use App\Livewire\Ordering\OrderTracker;
use App\Models\Order;
use App\Models\Reservation;
use App\Models\User;
use App\Services\Branch\ProvinceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Tests\Concerns\BuildsCampeFixtures;
use Tests\TestCase;

final class CustomerFlowTest extends TestCase
{
    use BuildsCampeFixtures;
    use RefreshDatabase;

    private function checkoutParams(int $typeId, int $offset = 10, int $nights = 2): array
    {
        $today = now('Asia/Ho_Chi_Minh')->startOfDay();

        return ['type' => $typeId, 'check_in' => $today->copy()->addDays($offset)->toDateString(), 'check_out' => $today->copy()->addDays($offset + $nights)->toDateString(), 'guests' => 2, 'quantity' => 1];
    }

    public function test_stay_checkout_books_with_server_price_and_double_submit_is_idempotent(): void
    {
        $branch = $this->branch();
        $type = $this->accommodationType($branch, units: 2, price: '800000.00');
        $this->actingAs($customer = User::factory()->create(['phone' => '0912345678']));

        $component = Livewire::test(StayCheckout::class, ['branch' => $branch, 'params' => $this->checkoutParams($type->id)])
            ->assertSee('1.600.000 ₫')
            ->set('paymentMethod', 'pay_at_branch')
            ->call('confirm');

        $reservation = Reservation::query()->sole();
        $component->assertRedirect(route('reservations.show', $reservation));
        $this->assertSame('1600000.00', $reservation->total);
        $this->assertSame(ReservationStatus::Confirmed, $reservation->status);
        $this->assertSame($customer->id, $reservation->user_id);

        $component->call('confirm');
        $this->assertSame(1, Reservation::query()->count());
    }

    public function test_locked_stay_parameters_cannot_be_tampered_with(): void
    {
        $branch = $this->branch();
        $type = $this->accommodationType($branch);
        $this->actingAs(User::factory()->create());

        $this->expectException(CannotUpdateLockedPropertyException::class);

        Livewire::test(StayCheckout::class, ['branch' => $branch, 'params' => $this->checkoutParams($type->id)])
            ->set('typeId', 999);
    }

    public function test_stay_checkout_displays_the_selected_room_gallery(): void
    {
        $branch = $this->branch();
        $type = $this->accommodationType($branch);
        $type->update([
            'cover_image_path' => 'accommodation/room-cover.jpg',
            'gallery_image_paths' => ['accommodation/room-bed.jpg', 'accommodation/room-deck.jpg'],
        ]);
        $other = $this->accommodationType($branch);
        $other->update(['gallery_image_paths' => ['accommodation/other-room.jpg']]);

        $this->actingAs($this->customer())
            ->get(route('checkout.stay', ['branch' => $branch] + $this->checkoutParams($type->id)))
            ->assertOk()
            ->assertSee('Ảnh chi tiết hạng phòng')
            ->assertSee('accommodation/room-cover.jpg')
            ->assertSee('accommodation/room-bed.jpg')
            ->assertSee('accommodation/room-deck.jpg')
            ->assertDontSee('other-room.jpg');
    }

    public function test_checkout_rejects_a_type_from_another_branch(): void
    {
        $branch = $this->branch();
        $foreign = $this->accommodationType($this->branch());
        $this->actingAs(User::factory()->create(['phone' => '0912345678']));

        Livewire::test(StayCheckout::class, ['branch' => $branch, 'params' => $this->checkoutParams($foreign->id)])
            ->call('confirm')
            ->assertHasErrors('booking');

        $this->assertSame(0, Reservation::query()->count());
    }

    public function test_menu_cart_and_order_checkout_use_server_prices(): void
    {
        $branch = $this->branch();
        $m = $this->menuProduct($branch);
        $this->actingAs(User::factory()->create(['phone' => '0912345678']));

        Livewire::test(MenuBoard::class, ['branch' => $branch])
            ->call('configure', $m['product']->id)
            ->set('variantId', $m['large'])
            ->set("selections.{$m['product']->modifierGroups()->where('name', 'Extras')->value('id')}", [$m['shot']])
            ->set('quantity', 2)
            ->call('add')
            ->assertSet('configuringProductId', null)
            ->assertSee('120.000 ₫'); // (50k + 10k) × 2, Temperature defaulted to the first option

        Livewire::test(OrderCheckout::class, ['branch' => $branch])
            ->assertSee('120.000 ₫')
            ->call('placeOrder');

        $order = Order::query()->sole();
        $this->assertSame('120000.00', $order->total);
        $this->assertSame(OrderStatus::Pending, $order->status);
        $this->assertSame(PaymentStatus::Pending, $order->payments()->sole()->status);
    }

    public function test_menu_board_refuses_products_not_on_this_branch_menu(): void
    {
        $branch = $this->branch();
        $other = $this->menuProduct($this->branch());
        $this->actingAs(User::factory()->create());

        Livewire::test(MenuBoard::class, ['branch' => $branch])
            ->call('configure', $other['product']->id)
            ->assertSet('configuringProductId', null);
    }

    public function test_customers_cannot_see_other_customers_orders_or_reservations(): void
    {
        $branch = $this->branch();
        $reservation = $this->book($this->accommodationType($branch), $this->stay(5, 1));
        $order = Order::factory()->create(['branch_id' => $branch->id]);
        $intruder = User::factory()->create();

        $this->actingAs($intruder)->get("/reservations/{$reservation->code}")->assertNotFound();
        $this->actingAs($intruder)->post("/reservations/{$reservation->code}/cancel")->assertNotFound();
        $this->actingAs($intruder)->get("/orders/{$order->code}")->assertNotFound();
        $this->actingAs($intruder)->get('/payments/'.$reservation->payments()->first()->reference.'/pay')->assertNotFound();

        Livewire::actingAs($intruder)->test(OrderTracker::class, ['order' => $order])->assertForbidden();
    }

    public function test_customer_cancels_own_reservation_from_account(): void
    {
        $customer = User::factory()->create();
        $reservation = $this->book($this->accommodationType(), $this->stay(5, 1), $customer);

        $this->actingAs($customer)->post("/reservations/{$reservation->code}/cancel", ['reason' => 'Plans changed'])
            ->assertRedirect(route('reservations.show', $reservation));

        $this->assertSame(ReservationStatus::Cancelled, $reservation->fresh()->status);
    }

    public function test_sandbox_page_approves_through_signed_webhook_and_is_hidden_in_production(): void
    {
        $customer = User::factory()->create();
        $reservation = $this->book($this->accommodationType(), $this->stay(5, 1), $customer, PaymentMethod::Online);
        $payment = $reservation->payments()->sole();

        $this->actingAs($customer)->get("/payments/{$payment->reference}/pay")->assertRedirect(route('payments.sandbox.show', $payment->reference));
        $this->actingAs($customer)->post("/payments/sandbox/{$payment->reference}", ['outcome' => 'approve'])->assertRedirect(route('reservations.show', $reservation));

        $this->assertSame(PaymentStatus::Succeeded, $payment->fresh()->status);
        $this->assertSame(ReservationStatus::Confirmed, $reservation->fresh()->status);
        $this->assertDatabaseHas('payment_events', ['gateway' => 'sandbox', 'payment_id' => $payment->id]);

        $this->app['env'] = 'production';
        $this->actingAs($customer)->get("/payments/sandbox/{$payment->reference}")->assertNotFound();
    }

    public function test_province_cache_works_with_a_serializing_store(): void
    {
        config(['cache.default' => 'file']);
        Cache::forget(ProvinceService::CACHE_KEY);
        $this->branch();

        $first = app(ProvinceService::class)->withPublicBranchCounts();
        $second = app(ProvinceService::class)->withPublicBranchCounts(); // served from the file cache

        $this->assertEquals($first->pluck('public_branches_count', 'id'), $second->pluck('public_branches_count', 'id'));
        Cache::forget(ProvinceService::CACHE_KEY);
    }
}
