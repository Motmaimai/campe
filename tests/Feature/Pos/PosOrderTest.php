<?php

declare(strict_types=1);

namespace Tests\Feature\Pos;

use App\Data\CartLine;
use App\Data\PosSale;
use App\Enums\Order\OrderChannel;
use App\Enums\Order\OrderStatus;
use App\Enums\Order\OrderType;
use App\Enums\Payment\PaymentMethod;
use App\Enums\Payment\PaymentStatus;
use App\Exceptions\Domain\InvalidOrder;
use App\Exceptions\Domain\InvalidStateTransition;
use App\Exceptions\Domain\MenuItemUnavailable;
use App\Exceptions\Domain\PaymentException;
use App\Exceptions\Domain\PosPriceChanged;
use App\Livewire\Pos\PosOrders;
use App\Livewire\Pos\PosTerminal;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\BranchMenuItem;
use App\Models\Order;
use App\Models\Payment;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\Payment\PaymentSettingsService;
use App\Services\Pos\PosMenuService;
use App\Services\Pos\PosOrderService;
use App\Services\Reservation\ReservationService;
use App\Services\Stay\FolioService;
use App\Support\Money;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Concerns\BuildsCampeFixtures;
use Tests\TestCase;

final class PosOrderTest extends TestCase
{
    use BuildsCampeFixtures;
    use RefreshDatabase;

    private Branch $shop;

    /** @var array<string, mixed> */
    private array $m;

    protected function setUp(): void
    {
        parent::setUp();
        $this->shop = $this->branch();
        $this->m = $this->menuProduct($this->shop);
    }

    /** Large + iced + extra shot = 60,000 ₫ each. */
    private function lines(int $qty = 2): array
    {
        return [new CartLine('a', $this->m['product']->id, $this->m['large'], [$this->m['iced'], $this->m['shot']], $qty, 'ít đá')];
    }

    private function sale(array $overrides = []): PosSale
    {
        $args = array_merge([
            'type' => OrderType::Takeaway,
            'method' => PaymentMethod::Cash,
            'idempotencyKey' => 'pos-1',
            'expectedSubtotal' => 120000,
            'tendered' => Money::of('200000'),
        ], $overrides);

        return new PosSale(...$args);
    }

    private function checkout(?User $staff = null, array $overrides = [], ?array $lines = null, ?Branch $branch = null): Order
    {
        return app(PosOrderService::class)->checkout($staff ?? User::factory()->staff($this->shop)->create(), $branch ?? $this->shop, $lines ?? $this->lines(), $this->sale($overrides));
    }

    private function enableVietQr(bool $enabled = true): void
    {
        app(PaymentSettingsService::class)->updateVietQr(User::factory()->superAdmin()->create(), [
            'enabled' => $enabled, 'bank_bin' => '970422', 'account_number' => '0981772022',
            'account_name' => 'Campe', 'sepay_webhook_token' => null,
        ]);
        $this->app->forgetScopedInstances();
    }

    public function test_cash_sale_creates_a_paid_confirmed_counter_order_with_change(): void
    {
        $staff = User::factory()->staff($this->shop)->create();
        $order = $this->checkout($staff);

        $this->assertSame(OrderChannel::Pos, $order->channel);
        $this->assertSame(OrderStatus::Confirmed, $order->status);
        $this->assertNull($order->user_id);
        $this->assertSame($staff->id, $order->created_by);
        $this->assertSame('120000.00', $order->total);
        $this->assertSame('ít đá', $order->items->sole()->note);
        $this->assertSame(['Iced', 'Extra shot'], $order->items->sole()->modifiers->pluck('option_name')->all());

        $payment = $order->payments()->sole();
        $this->assertSame(PaymentMethod::Cash, $payment->method);
        $this->assertSame(PaymentStatus::Succeeded, $payment->status);
        $this->assertSame('120000.00', $payment->amount);
        $this->assertSame('200000.00', $payment->tendered_amount);
        $this->assertSame($staff->id, $payment->recorded_by);
        $this->assertTrue(AuditLog::query()->where('action', 'pos.cash_collected')->exists());
    }

    public function test_cash_underpayment_is_refused(): void
    {
        $this->expectException(PaymentException::class);
        $this->checkout(overrides: ['tendered' => Money::of('100000')]);
    }

    public function test_empty_cart_is_refused(): void
    {
        $this->expectException(InvalidOrder::class);
        $this->checkout(lines: []);
    }

    public function test_sold_out_item_is_refused(): void
    {
        BranchMenuItem::query()->where('branch_id', $this->shop->id)->update(['is_available' => false]);

        $this->expectException(MenuItemUnavailable::class);
        $this->checkout();
    }

    public function test_price_changed_since_display_is_refused(): void
    {
        ProductVariant::query()->whereKey($this->m['large'])->sole()->update(['price' => '55000.00']);

        try {
            $this->checkout();
            $this->fail('Expected PosPriceChanged');
        } catch (PosPriceChanged) {
            $this->assertSame(0, Order::query()->count());
        }
    }

    public function test_size_and_toppings_are_priced_on_the_server(): void
    {
        $order = $this->checkout(overrides: ['expectedSubtotal' => 102000], lines: [
            new CartLine('a', $this->m['product']->id, $this->m['small'], [$this->m['hot'], $this->m['oat']], 1, null),     // 40k + 12k
            new CartLine('b', $this->m['product']->id, $this->m['large'], [$this->m['iced']], 1, null),                     // 50k
        ]);

        $this->assertSame('102000.00', $order->subtotal);
        $this->assertSame(['52000.00', '50000.00'], $order->items->pluck('line_total')->all());
    }

    public function test_required_option_missing_is_refused(): void
    {
        $this->expectException(MenuItemUnavailable::class);
        $this->checkout(overrides: ['expectedSubtotal' => 40000], lines: [new CartLine('a', $this->m['product']->id, $this->m['small'], [], 1, null)]);
    }

    public function test_double_submit_returns_the_same_order(): void
    {
        $staff = User::factory()->staff($this->shop)->create();
        $first = $this->checkout($staff);
        $second = $this->checkout($staff);

        $this->assertTrue($first->is($second));
        $this->assertSame(1, Order::query()->count());
        $this->assertSame(1, Payment::query()->count());
    }

    public function test_discount_requires_permission_and_reason_and_is_audited(): void
    {
        try {
            $this->checkout(overrides: ['discount' => Money::of('20000'), 'discountReason' => 'Khách quen']);
            $this->fail('Staff may not discount');
        } catch (AuthorizationException) {
        }

        $admin = User::factory()->branchAdmin($this->shop)->create();

        try {
            $this->checkout($admin, ['discount' => Money::of('20000'), 'idempotencyKey' => 'k2']);
            $this->fail('Reason required');
        } catch (InvalidOrder) {
        }

        $order = $this->checkout($admin, ['discount' => Money::of('20000'), 'discountReason' => 'Khách quen', 'idempotencyKey' => 'k3']);

        $this->assertSame('20000.00', $order->discount_total);
        $this->assertSame('100000.00', $order->total);
        $this->assertSame('100000.00', $order->payments()->sole()->amount);
        $this->assertTrue(AuditLog::query()->where('action', 'pos.discount_applied')->exists());
    }

    public function test_vietqr_sale_waits_for_confirmation_and_only_permitted_staff_confirm(): void
    {
        Storage::fake('local');
        $this->enableVietQr();
        $staff = User::factory()->staff($this->shop)->create();
        $order = $this->checkout($staff, ['method' => PaymentMethod::VietQr, 'tendered' => null]);

        $this->assertSame(OrderStatus::AwaitingPayment, $order->status);
        $this->assertSame(PaymentStatus::Pending, $order->payments()->sole()->status);

        try {
            app(PosOrderService::class)->confirmTransfer($staff, $order);
            $this->fail('Staff need a screenshot to confirm a transfer');
        } catch (PaymentException) {
        }
        $this->assertSame(OrderStatus::AwaitingPayment, $order->fresh()->status);

        $admin = User::factory()->branchAdmin($this->shop)->create();
        $order = app(PosOrderService::class)->confirmTransfer($admin, $order, UploadedFile::fake()->image('ck.png'));
        $order = app(PosOrderService::class)->confirmTransfer($admin, $order->fresh()); // repeat: no second capture

        $this->assertSame(OrderStatus::Confirmed, $order->status);
        $this->assertSame(1, $order->payments()->where('status', PaymentStatus::Succeeded)->count());
        $this->assertTrue(AuditLog::query()->where('action', 'payment.transfer_confirmed_with_proof')->exists());
    }

    public function test_staff_confirm_a_pos_transfer_with_a_screenshot_on_both_screens(): void
    {
        Storage::fake('local');
        $this->enableVietQr();
        $staff = User::factory()->staff($this->shop)->create();
        $orderA = $this->checkout($staff, ['method' => PaymentMethod::VietQr, 'tendered' => null, 'idempotencyKey' => 'qa']);
        $orderB = $this->checkout($staff, ['method' => PaymentMethod::VietQr, 'tendered' => null, 'idempotencyKey' => 'qb']);
        $this->actingAs($staff);

        // POS screen (renderless): refused without a photo, accepted with one.
        $pos = Livewire::test(PosTerminal::class);
        $this->assertFalse($pos->call('confirmTransfer', $orderA->code)->effects['returns'][0]['ok']);
        $res = $pos->set('proof', UploadedFile::fake()->image('ck.png', 400, 800))
            ->call('confirmTransfer', $orderA->code)->effects['returns'][0];
        $this->assertTrue($res['ok']);
        $this->assertTrue($res['order']['paid']);

        $payment = $orderA->payments()->sole();
        $this->assertSame(PaymentStatus::Succeeded, $payment->status);
        $this->assertSame($staff->id, $payment->recorded_by);
        Storage::disk('local')->assertExists($payment->proof_path);
        $this->assertTrue(AuditLog::query()->where('action', 'payment.transfer_confirmed_with_proof')->exists());

        // Order screen: same rule.
        Livewire::test(PosOrders::class)->call('select', $orderB->code)
            ->assertSee('Xác nhận đã nhận chuyển khoản')
            ->call('confirmTransfer')->assertHasErrors('proof')
            ->set('proof', UploadedFile::fake()->image('ck.jpg'))
            ->call('confirmTransfer')->assertSee('Đã xác nhận nhận chuyển khoản')->assertSee('ảnh GD');
        $this->assertSame(OrderStatus::Confirmed, $orderB->fresh()->status);
        $this->assertSame(1, $orderB->payments()->count(), 'no second payment');
        $this->get(route('staff.payments.proof', $orderB->payments()->sole()->reference))->assertOk();

        // Another branch cannot confirm or see the proof.
        $other = User::factory()->staff($this->branch())->create();
        $this->actingAs($other)->get(route('staff.payments.proof', $payment->reference))->assertNotFound();
        $this->expectException(AuthorizationException::class);
        app(PosOrderService::class)->confirmTransfer($other, $orderA->fresh(), UploadedFile::fake()->image('x.png'));
    }

    public function test_vietqr_is_not_offered_when_disabled(): void
    {
        $this->enableVietQr(false);
        $this->expectException(PaymentException::class);
        $this->checkout(overrides: ['method' => PaymentMethod::VietQr, 'tendered' => null]);
    }

    public function test_charge_to_stay_needs_an_in_house_guest_of_this_branch(): void
    {
        $stay = $this->book($this->accommodationType($this->shop), $this->stay(0, 2));
        $staff = User::factory()->staff($this->shop)->create();

        try {
            $this->checkout($staff, ['method' => PaymentMethod::ChargeToStay, 'tendered' => null, 'reservationId' => $stay->id]);
            $this->fail('Not checked in yet');
        } catch (PaymentException) {
        }

        app(ReservationService::class)->checkIn($staff, $stay);
        $order = $this->checkout($staff, ['method' => PaymentMethod::ChargeToStay, 'tendered' => null, 'reservationId' => $stay->id, 'idempotencyKey' => 'k2']);

        $this->assertSame(OrderStatus::Confirmed, $order->status);
        $this->assertSame($stay->user_id, $order->user_id);
        $this->assertSame(0, $order->payments()->count());
        $this->assertTrue(app(FolioService::class)->for($stay->fresh())->chargedOrders->contains('id', $order->id));
    }

    public function test_table_service_needs_a_location(): void
    {
        $this->expectException(InvalidOrder::class);
        $this->checkout(overrides: ['type' => OrderType::DineIn]);
    }

    public function test_online_only_types_are_refused_at_the_counter(): void
    {
        $this->expectException(InvalidOrder::class);
        $this->checkout(overrides: ['type' => OrderType::SiteDelivery, 'location' => 'Lều 3']);
    }

    public function test_customers_and_other_branch_staff_cannot_sell(): void
    {
        $other = $this->branch();

        foreach ([$this->customer(), User::factory()->staff($other)->create()] as $user) {
            try {
                $this->checkout($user);
                $this->fail('Should be refused');
            } catch (AuthorizationException) {
            }
        }

        $this->assertSame(0, Order::query()->count());
    }

    public function test_staff_cannot_ring_up_on_another_branch_through_the_terminal(): void
    {
        $other = $this->branch();
        $staff = User::factory()->staff($this->shop)->create();

        $this->actingAs($staff)->get(route('staff.pos', ['branch' => $other->id]))->assertForbidden();
        $this->actingAs($staff)->get(route('staff.pos'))->assertOk()->assertSee('Campe')->assertSeeLivewire(PosTerminal::class);
        $this->actingAs($this->customer())->get(route('staff.pos'))->assertForbidden();

        // Legacy URLs: GET-only permanent redirects that keep the query; the target still enforces access.
        $this->actingAs($staff)->get('/pos?branch='.$other->id)->assertStatus(301)->assertRedirect(route('staff.pos', ['branch' => $other->id]));
        $this->actingAs($staff)->get('/pos/orders')->assertRedirect(route('staff.orders'));
        $this->actingAs($staff)->post('/pos')->assertStatus(405);
    }

    public function test_print_and_order_detail_are_branch_scoped(): void
    {
        $order = $this->checkout();
        $otherStaff = User::factory()->staff($this->branch())->create();

        $this->actingAs($otherStaff)->get(route('staff.orders.print', $order))->assertForbidden();
        $this->actingAs(User::factory()->staff($this->shop)->create())
            ->get(route('staff.orders.print', [$order, 'kind' => 'receipt', 'paper' => '58']))
            ->assertOk()->assertSee($order->code)->assertSee('ĐÃ THANH TOÁN')->assertSee('Tiền thối');
        $this->actingAs(User::factory()->staff($this->shop)->create())
            ->get(route('staff.orders.print', [$order, 'kind' => 'kitchen']))
            ->assertOk()->assertSee('PHIẾU PHA CHẾ')->assertSee('ít đá');
    }

    public function test_cancel_rules(): void
    {
        $staff = User::factory()->staff($this->shop)->create();
        $paid = $this->checkout($staff);
        $pos = app(PosOrderService::class);

        try {
            $pos->cancel($staff, $paid, 'Khách đổi ý');
            $this->fail('Staff cannot cancel a paid order');
        } catch (AuthorizationException) {
        }

        try {
            $pos->cancel($staff, $paid, '');
            $this->fail('Reason required');
        } catch (InvalidOrder) {
        }

        $admin = User::factory()->branchAdmin($this->shop)->create();
        $cancelled = $pos->cancel($admin, $paid, 'Khách đổi ý');
        $this->assertSame(OrderStatus::Cancelled, $cancelled->status);
        $this->assertSame(PaymentStatus::Refunded, $paid->payments()->sole()->status);

        $this->expectException(InvalidStateTransition::class);
        $pos->cancel($admin, $cancelled, 'Lần nữa');
    }

    public function test_completed_order_cannot_be_cancelled_and_steps_follow_the_enum(): void
    {
        $staff = User::factory()->staff($this->shop)->create();
        $order = $this->checkout($staff);
        $pos = app(PosOrderService::class);

        foreach ([OrderStatus::Preparing, OrderStatus::Ready, OrderStatus::Completed] as $expected) {
            $order = $pos->advance($staff, $order);
            $this->assertSame($expected, $order->status);
        }

        try {
            $pos->advance($staff, $order);
            $this->fail('No step after completed');
        } catch (InvalidOrder) {
        }

        $this->expectException(InvalidStateTransition::class);
        $pos->cancel(User::factory()->branchAdmin($this->shop)->create(), $order, 'Muộn');
    }

    public function test_menu_cache_is_invalidated_when_a_price_changes(): void
    {
        $menu = app(PosMenuService::class);
        $before = collect($menu->catalog($this->shop)['products'])->firstWhere('id', $this->m['product']->id);

        ProductVariant::query()->whereKey($this->m['small'])->sole()->update(['price' => '45000.00']);
        $after = collect($menu->catalog($this->shop)['products'])->firstWhere('id', $this->m['product']->id);

        $this->assertSame(40000, $before['variants'][0]['price']);
        $this->assertSame(45000, $after['variants'][0]['price']);
        $this->assertFalse($after['quick_add']); // two sizes + a required group
    }

    public function test_terminal_checkout_through_livewire_is_idempotent_and_reports_price_changes(): void
    {
        $staff = User::factory()->staff($this->shop)->create();
        $lines = [['product_id' => $this->m['product']->id, 'variant_id' => $this->m['large'], 'option_ids' => [$this->m['iced'], $this->m['shot']], 'quantity' => 2, 'note' => '']];
        $sale = ['key' => 'lw-1', 'type' => 'takeaway', 'method' => 'cash', 'expected_subtotal' => 120000, 'tendered' => 150000, 'branch_id' => 999];

        $component = Livewire::actingAs($staff)->test(PosTerminal::class);
        $first = $component->call('checkout', $lines, $sale)->effects['returns'][0];
        $again = $component->call('checkout', $lines, $sale)->effects['returns'][0];

        $this->assertTrue($first['ok']);
        $this->assertSame($first['order']['code'], $again['order']['code']);
        $this->assertSame('30.000 ₫', str_replace("\u{a0}", ' ', $first['order']['change']));
        $this->assertSame($this->shop->id, Order::query()->sole()->branch_id); // submitted branch_id ignored

        $stale = $component->call('checkout', $lines, ['expected_subtotal' => 100000, 'key' => 'lw-2'] + $sale)->effects['returns'][0];
        $this->assertFalse($stale['ok']);
        $this->assertArrayHasKey('catalog', $stale);
    }

    public function test_orders_screen_lists_only_this_branch(): void
    {
        $mine = $this->checkout();
        $otherBranch = $this->branch();
        $this->menuProduct($otherBranch);
        $staff = User::factory()->staff($this->shop)->create();

        Livewire::actingAs($staff)->test(PosOrders::class)
            ->set('tab', 'recent')
            ->assertSee($mine->code)
            ->call('select', $mine->code)
            ->assertSee('Phiếu pha chế');

        $this->actingAs($staff)->get(route('staff.orders', ['branch' => $otherBranch->id]))->assertForbidden();

        // Customer-facing receipt: only this order's lines, no admin chrome, branch-checked.
        $this->actingAs($staff)->get(route('staff.orders.display', $mine))->assertOk()
            ->assertSee($mine->code)->assertSee('Tổng thanh toán')->assertSee('Đã thanh toán')->assertDontSee('Đăng xuất');
        $this->actingAs(User::factory()->staff($otherBranch)->create())->get(route('staff.orders.display', $mine))->assertForbidden();
    }
}
