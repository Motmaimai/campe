<?php

declare(strict_types=1);

namespace Tests\Feature\Public;

use App\Data\CartLine;
use App\Data\CheckoutDetails;
use App\Enums\Order\OrderStatus;
use App\Enums\Order\OrderType;
use App\Enums\Payment\PaymentMethod;
use App\Enums\Payment\PaymentStatus;
use App\Enums\Reservation\ReservationStatus;
use App\Exceptions\Domain\InvalidOrder;
use App\Filament\Resources\QrServiceLocations\QrServiceLocationResource;
use App\Livewire\Ordering\OrderCheckout;
use App\Livewire\Payment\PaymentPanel;
use App\Livewire\Pos\PosOrders;
use App\Models\Order;
use App\Models\User;
use App\Services\Order\CartService;
use App\Services\Order\OrderService;
use App\Services\Order\QrOrderingService;
use App\Services\Payment\PaymentService;
use App\Services\Pos\PosOrderService;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;
use Tests\Concerns\BuildsCampeFixtures;
use Tests\TestCase;

final class QrOrderingTest extends TestCase
{
    use BuildsCampeFixtures;
    use RefreshDatabase;

    public function test_table_qr_reuses_checkout_and_staff_can_confirm_cash_only_once(): void
    {
        $branch = $this->branch();
        $admin = User::factory()->branchAdmin($branch)->create();
        $location = app(QrOrderingService::class)->save($admin, null, ['code' => 'A05', 'name' => 'Bàn A05', 'area' => 'Sân vườn', 'is_active' => true]);
        $menu = $this->menuProduct($branch);

        $this->get(route('qr.menu', $location->token))->assertOk()->assertSee('Sân vườn · Bàn A05');
        $this->get(route('qr.checkout', $location->token))->assertOk();
        $this->actingAs($admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->get(QrServiceLocationResource::getUrl())->assertOk()->assertSee('Bàn A05');
        $this->get(route('qr.print', $location))->assertOk()->assertSee('<svg', false);

        $customer = User::factory()->create(['phone' => null]);
        $this->actingAs($customer);
        $this->get(route('qr.checkout', $location->token))->assertOk();
        $cart = app(CartService::class);
        $cart->forLocation($location->id)->add($branch, $menu['product']->id, $menu['small'], [$menu['iced']], 1, null);
        $this->assertSame([], $cart->lines($branch));
        Livewire::test(OrderCheckout::class, ['branch' => $branch, 'qrToken' => $location->token])
            ->assertSee('Sân vườn · Bàn A05')
            ->set('location', 'Sai vị trí')
            ->set('paymentMethod', PaymentMethod::Cash->value)->call('placeOrder')->assertHasNoErrors();

        $order = Order::query()->sole();
        $staff = User::factory()->staff($branch)->create();
        $this->assertSame($location->id, $order->qr_service_location_id);
        $this->assertSame('Sân vườn · Bàn A05', $order->delivery_location);
        $this->assertSame('40000.00', $order->total);
        $this->assertSame('', $order->customer_phone);
        $this->assertSame(PaymentStatus::Pending, $order->payments()->sole()->status);
        $pos = app(PosOrderService::class);
        $pos->confirmQrCash($staff, $order);
        $pos->confirmQrCash($staff, $order);
        $this->assertSame(OrderStatus::Pending, $order->refresh()->status);
        $this->assertSame($staff->id, $order->payments()->sole()->recorded_by);
        $this->assertSame(PaymentStatus::Succeeded, $order->payments()->sole()->status);
        $this->assertDatabaseCount('payments', 1);
    }

    public function test_guest_can_order_with_cash_and_follow_only_a_signed_tracking_link(): void
    {
        $branch = $this->branch();
        $admin = User::factory()->branchAdmin($branch)->create();
        $location = app(QrOrderingService::class)->save($admin, null, ['code' => 'A07', 'name' => 'Bàn A07', 'is_active' => true]);
        $menu = $this->menuProduct($branch);
        app(CartService::class)->forLocation($location->id)->add($branch, $menu['product']->id, $menu['small'], [$menu['iced']], 1, null);

        Livewire::test(OrderCheckout::class, ['branch' => $branch, 'qrToken' => $location->token])
            ->set('paymentMethod', PaymentMethod::Cash->value)
            ->call('placeOrder')->assertHasNoErrors();

        $order = Order::query()->sole();
        $this->assertNull($order->user_id);
        $this->assertSame($location->id, $order->qr_service_location_id);
        $this->assertSame(PaymentStatus::Pending, $order->payments()->sole()->status);
        $url = URL::temporarySignedRoute('qr.orders.track', now()->addHour(), ['code' => $order->code]);
        $this->get($url)->assertOk()->assertSeeText('Bàn A07')->assertSeeText($order->code);
        $this->get(route('qr.orders.track', $order->code))->assertForbidden();
        $this->get(str_replace($order->code, 'OUTSIDE', $url))->assertForbidden();
    }

    public function test_guest_room_vietqr_reuses_checkout_and_updates_after_capture(): void
    {
        $branch = $this->branch(['offers_site_delivery' => true]);
        $type = $this->accommodationType($branch);
        $unit = $type->units()->sole();
        $admin = User::factory()->branchAdmin($branch)->create();
        $location = app(QrOrderingService::class)->save($admin, null, [
            'code' => 'ROOM01', 'name' => 'Phòng 01', 'accommodation_unit_id' => $unit->id, 'is_active' => true,
        ]);
        $this->get(route('qr.checkout', $location->token))->assertForbidden();

        $stay = $this->book($type, $this->stay(1, 1));
        $stay->forceFill(['status' => ReservationStatus::CheckedIn])->save();
        $stay->units()->attach($unit);
        $this->get(route('qr.checkout', $location->token))->assertOk();

        $menu = $this->menuProduct($branch);
        $cart = [new CartLine('qr', $menu['product']->id, $menu['small'], [$menu['iced']], 1)];
        $details = new CheckoutDetails('Khách', '', null, OrderType::Pickup, 'Sai vị trí', qrToken: $location->token);
        $orders = app(OrderService::class);
        $hash = hash('sha256', 'guest-room-test');
        $first = $orders->place(null, $branch, $cart, $details, PaymentMethod::VietQr, 'guest-room-test', $hash);
        $same = $orders->place(null, $branch, $cart, $details, PaymentMethod::VietQr, 'guest-room-test', $hash);
        $this->assertSame($first->id, $same->id);
        $this->assertSame(OrderType::SiteDelivery, $first->type);
        $this->assertSame($unit->name, $first->delivery_location);
        $this->assertNull($first->reservation_id);
        $this->assertSame(OrderStatus::AwaitingPayment, $first->status);
        $payment = $first->payments()->sole();
        $url = URL::temporarySignedRoute('qr.orders.track', now()->addHour(), ['code' => $first->code]);
        $this->get($url)->assertOk()->assertSee('Mã VietQR thanh toán');
        app(PaymentService::class)->markSucceeded($payment);
        $this->assertSame(OrderStatus::Pending, $first->refresh()->status);
        $this->get($url)->assertOk()->assertDontSee('Mã VietQR thanh toán');
    }

    public function test_room_qr_requires_the_customer_to_be_checked_into_that_exact_unit(): void
    {
        $branch = $this->branch(['offers_site_delivery' => true]);
        $type = $this->accommodationType($branch, units: 2);
        [$first, $second] = $type->units()->get()->all();
        $admin = User::factory()->branchAdmin($branch)->create();
        $qr = app(QrOrderingService::class);
        $location = $qr->save($admin, null, ['code' => 'B01', 'name' => 'Phòng B01', 'accommodation_unit_id' => $first->id, 'is_active' => true]);
        $suggestion = $qr->suggestLocation($admin, $branch->id, $first->id);
        $this->assertMatchesRegularExpression('/^PHONG-[0-9A-F]{6}$/', $suggestion['code']);
        $this->assertSame($first->name, $suggestion['name']);

        $branch->update(['offers_site_delivery' => false]);
        $this->get(route('qr.menu', $location->token))->assertOk()->assertSee('Chi nhánh hiện chưa bật giao đồ uống tới phòng.');
        $this->actingAs($this->customer())->get(route('qr.checkout', $location->token))->assertNotFound();
        $branch->update(['offers_site_delivery' => true]);
        $customer = $this->customer();
        $stay = $this->book($type, $this->stay(2, 1), $customer);
        $stay->forceFill(['status' => ReservationStatus::CheckedIn])->save();
        $stay->units()->sync([$second->id]);
        $this->actingAs($customer)->get(route('qr.checkout', $location->token))->assertForbidden();
        $stay->units()->sync([$first->id]);
        $this->get(route('qr.checkout', $location->token))->assertOk();

        $menu = $this->menuProduct($branch);
        $line = new CartLine('qr', $menu['product']->id, $menu['small'], [$menu['iced']], 1);
        $details = new CheckoutDetails('Khách', '0912345678', null, OrderType::Pickup, 'Vị trí tự nhập', qrToken: $location->token);
        $order = app(OrderService::class)->place($customer, $branch, [$line], $details, PaymentMethod::ChargeToStay, 'room-qr');
        $this->assertSame(OrderType::SiteDelivery, $order->type);
        $this->assertSame($first->name, $order->delivery_location);
        $this->assertSame($stay->id, $order->reservation_id);

        $stay->forceFill(['status' => ReservationStatus::CheckedOut])->save();
        $this->expectException(InvalidOrder::class);
        app(OrderService::class)->place($customer, $branch, [$line], $details, PaymentMethod::ChargeToStay, 'another-room-qr');
    }

    public function test_rotating_qr_revokes_old_links_and_other_branch_cannot_print(): void
    {
        $branch = $this->branch();
        $admin = User::factory()->branchAdmin($branch)->create();
        $other = User::factory()->branchAdmin($this->branch())->create();
        $service = app(QrOrderingService::class);
        $location = $service->save($admin, null, ['code' => 'A01', 'name' => 'Bàn A01', 'is_active' => true]);
        $old = $location->token;
        $this->actingAs($other)->get(route('qr.print', $location))->assertNotFound();

        $service->rotate($admin, $location);
        $this->get(route('qr.menu', $old))->assertNotFound();
        $this->get(route('qr.menu', $location->refresh()->token))->assertOk();

        $this->expectException(AuthorizationException::class);
        $service->rotate($other, $location);
    }

    public function test_vietqr_order_waits_for_verified_payment_and_reuses_its_order_on_retry(): void
    {
        Storage::fake('local');
        $branch = $this->branch();
        $admin = User::factory()->branchAdmin($branch)->create();
        $location = app(QrOrderingService::class)->save($admin, null, [
            'code' => 'A06', 'name' => 'Bàn A06', 'is_active' => true,
        ]);
        $menu = $this->menuProduct($branch);
        $customer = $this->customer();
        $line = new CartLine('qr', $menu['product']->id, $menu['small'], [$menu['iced']], 2);
        $details = new CheckoutDetails('Khách', '0912345678', null, OrderType::Pickup, qrToken: $location->token);
        $orders = app(OrderService::class);

        $order = $orders->place($customer, $branch, [$line], $details, PaymentMethod::VietQr, 'table-vietqr');
        $retry = $orders->place($customer, $branch, [$line], $details, PaymentMethod::VietQr, 'table-vietqr');
        $this->assertTrue($order->is($retry));
        $this->assertSame(OrderStatus::AwaitingPayment, $order->status);
        $payment = $order->payments()->sole();
        $this->assertSame('80000.00', $payment->amount);
        $this->assertSame(PaymentStatus::Pending, $payment->status);

        app(PaymentService::class)->reportCustomerTransfer($customer, $payment, UploadedFile::fake()->image('receipt.png'));
        $staff = User::factory()->staff($branch)->create();
        $this->actingAs($staff);
        Livewire::test(PosOrders::class)->call('select', $order->code)
            ->assertSee('Mở biên lai để đối soát')
            ->assertDontSee('Ảnh chụp giao dịch')
            ->call('confirmTransfer')->assertHasNoErrors()->assertSee('Đã xác nhận nhận chuyển khoản');
        $this->assertSame($staff->id, $payment->refresh()->recorded_by);
        $this->assertNull($payment->proof_path);
        $this->assertSame(OrderStatus::Pending, $order->refresh()->status);
        $this->assertDatabaseCount('orders', 1);
    }

    public function test_customer_can_send_private_receipt_and_branch_staff_can_cancel_without_capturing_payment(): void
    {
        Storage::fake('local');
        $branch = $this->branch();
        $customer = $this->customer();
        $menu = $this->menuProduct($branch);
        $line = new CartLine('receipt', $menu['product']->id, $menu['small'], [$menu['iced']], 1);
        $details = new CheckoutDetails('Khách', '', null, OrderType::Pickup);
        $order = app(OrderService::class)->place($customer, $branch, [$line], $details, PaymentMethod::VietQr, 'receipt-vietqr');
        $payment = $order->payments()->sole();

        $this->actingAs($customer);
        Livewire::test(PaymentPanel::class, ['payment' => $payment])
            ->set('customerProof', UploadedFile::fake()->image('receipt.png'))
            ->call('reportTransfer')->assertHasNoErrors()->assertSee('Đã gửi biên lai');
        $payment->refresh();
        Storage::disk('local')->assertExists($payment->customer_proof_path);
        $this->assertSame(PaymentStatus::Pending, $payment->status);
        $this->assertSame(OrderStatus::AwaitingPayment, $order->refresh()->status);
        $proofUrl = route('staff.payments.proof', ['reference' => $payment->reference, 'source' => 'customer']);
        $this->actingAs(User::factory()->staff($this->branch())->create())->get($proofUrl)->assertNotFound();
        $staff = User::factory()->staff($branch)->create();
        $this->actingAs($staff)->get($proofUrl)->assertOk();

        app(PosOrderService::class)->cancel($staff, $order, 'Thông tin giao dịch không khớp');
        $this->assertSame(OrderStatus::Cancelled, $order->refresh()->status);
        $this->assertSame(PaymentStatus::Cancelled, $payment->refresh()->status);
        $this->assertSame('Thông tin giao dịch không khớp', $order->cancellation_reason);
    }
}
