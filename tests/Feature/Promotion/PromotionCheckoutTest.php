<?php

declare(strict_types=1);

namespace Tests\Feature\Promotion;

use App\Data\CartLine;
use App\Data\CheckoutDetails;
use App\Data\PosSale;
use App\Enums\Order\OrderStatus;
use App\Enums\Order\OrderType;
use App\Enums\Payment\PaymentMethod;
use App\Enums\Promotion\DiscountType;
use App\Enums\Promotion\PromotionChannel;
use App\Enums\Promotion\RedemptionStatus;
use App\Exceptions\Domain\PosPriceChanged;
use App\Exceptions\Domain\PromotionUnavailable;
use App\Livewire\Booking\StayCheckout;
use App\Livewire\Ordering\MenuBoard;
use App\Livewire\Ordering\OrderCheckout;
use App\Models\AccommodationType;
use App\Models\Order;
use App\Models\PromotionRedemption;
use App\Models\Reservation;
use App\Models\User;
use App\Services\Order\OrderService;
use App\Services\Pos\PosOrderService;
use App\Services\Promotion\PromotionService;
use App\Services\Reservation\AccommodationPricingService;
use App\Services\Reservation\ReservationService;
use App\Services\Stay\FolioService;
use App\Support\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\Concerns\BuildsCampeFixtures;
use Tests\Concerns\BuildsPromotions;
use Tests\TestCase;

/** Promotions applied by the server across stays, online orders and POS; usage counted and given back. */
final class PromotionCheckoutTest extends TestCase
{
    use BuildsCampeFixtures;
    use BuildsPromotions;
    use RefreshDatabase;

    private function bookWithCode(AccommodationType $type, ?string $code, ?User $customer = null): Reservation
    {
        return app(ReservationService::class)->book(
            $customer ?? $this->customer(), $type, $this->stay(10, 2), 2, 1, $this->guest(),
            PaymentMethod::PayAtBranch, (string) Str::uuid(), promotionCode: $code,
        );
    }

    private function quoteStay(AccommodationType $type, ?string $code, ?int $userId = null)
    {
        $service = app(PromotionService::class);
        $quote = app(AccommodationPricingService::class)->quote($type, $this->stay(10, 2));

        return $service->quote($service->contextForStay($type, $quote, $userId), $code);
    }

    // ------------------------------------------------------------ evaluation

    public function test_percent_discount_is_capped_and_fixed_discount_never_exceeds_the_subtotal(): void
    {
        $type = $this->accommodationType(price: '1000000.00'); // 2 nights = 2,000,000
        $this->promotion(['code' => 'PCT', 'discount_value' => '15.00', 'max_discount' => '250000.00']);
        $this->promotion(['code' => 'BIG', 'discount_type' => DiscountType::Fixed, 'discount_value' => '9000000.00']);

        $this->assertSame('250000.00', $this->quoteStay($type, 'pct')->discount->toDecimal());
        $this->assertSame('2000000.00', $this->quoteStay($type, 'BIG')->discount->toDecimal());
    }

    public function test_code_conditions_give_customer_facing_reasons(): void
    {
        $type = $this->accommodationType(price: '1000000.00');
        $this->promotion(['code' => 'MIN', 'min_subtotal' => '5000000.00']);
        $this->promotion(['code' => 'LATER', 'starts_at' => now()->addDay()]);
        $this->promotion(['code' => 'OVER', 'ends_at' => now()->subMinute()]);
        $this->promotion(['code' => 'POSONLY', 'channels' => [PromotionChannel::Pos->value]]);
        $this->promotion(['code' => 'PAUSED', 'is_active' => false]);
        $this->promotion(['code' => 'FULL', 'usage_limit' => 1, 'used_count' => 1]);

        $this->assertStringContainsString('tối thiểu', (string) $this->quoteStay($type, 'MIN')->codeError);
        $this->assertStringContainsString('hiệu lực từ', (string) $this->quoteStay($type, 'LATER')->codeError);
        $this->assertSame('Mã giảm giá đã hết hạn.', $this->quoteStay($type, 'OVER')->codeError);
        $this->assertSame('Mã này không áp dụng cho loại đơn này.', $this->quoteStay($type, 'POSONLY')->codeError);
        $this->assertSame('Mã giảm giá không còn hiệu lực.', $this->quoteStay($type, 'PAUSED')->codeError);
        $this->assertSame('Mã đã hết lượt sử dụng.', $this->quoteStay($type, 'FULL')->codeError);
        $this->assertSame('Mã giảm giá không tồn tại.', $this->quoteStay($type, 'NOPE')->codeError);
        $this->assertTrue($this->quoteStay($type, 'MIN')->discount->isZero());
    }

    public function test_item_targets_discount_only_the_targeted_part(): void
    {
        $branch = $this->branch();
        $targeted = $this->accommodationType($branch, price: '1000000.00');
        $other = $this->accommodationType($branch, price: '1000000.00');
        $this->promotion(['code' => 'CABIN', 'accommodation_type_ids' => [$targeted->id]]);

        $this->assertSame('200000.00', $this->quoteStay($targeted, 'CABIN')->discount->toDecimal());
        $this->assertNotNull($this->quoteStay($other, 'CABIN')->codeError);
    }

    public function test_stacking_rules(): void
    {
        $type = $this->accommodationType(price: '1000000.00'); // 2,000,000
        // Automatic: a single 5% and two stackable fixed ones (60k + 70k = 130k > 100k).
        $this->promotion(['code' => null, 'name' => 'Auto 5%', 'discount_value' => '5.00']);
        $this->promotion(['code' => null, 'name' => 'Stack A', 'discount_type' => DiscountType::Fixed, 'discount_value' => '60000.00', 'is_stackable' => true]);
        $this->promotion(['code' => null, 'name' => 'Stack B', 'discount_type' => DiscountType::Fixed, 'discount_value' => '70000.00', 'is_stackable' => true]);
        $this->promotion(['code' => 'SOLO', 'discount_type' => DiscountType::Fixed, 'discount_value' => '50000.00']);
        $this->promotion(['code' => 'PLUS', 'discount_type' => DiscountType::Fixed, 'discount_value' => '10000.00', 'is_stackable' => true]);

        // No code: the larger of best single (100k) vs all stackable (130k).
        $this->assertSame('130000.00', $this->quoteStay($type, null)->discount->toDecimal());
        // A non-stackable code is applied alone, even if automatic ones were larger.
        $this->assertSame('50000.00', $this->quoteStay($type, 'SOLO')->discount->toDecimal());
        // A stackable code adds the stackable automatic promotions.
        $this->assertSame('140000.00', $this->quoteStay($type, 'PLUS')->discount->toDecimal());
    }

    // ------------------------------------------------------------ stays

    public function test_booking_with_a_code_stores_the_discount_records_the_use_and_flows_into_the_folio(): void
    {
        $type = $this->accommodationType(price: '1000000.00');
        $promotion = $this->promotion(['code' => 'SAVE10']);

        $reservation = $this->bookWithCode($type, ' save10 ');

        $this->assertSame('2000000.00', $reservation->subtotal);
        $this->assertSame('200000.00', $reservation->discount_total);
        $this->assertSame('1800000.00', $reservation->total);
        $this->assertSame('SAVE10', $reservation->booking_policy_snapshot['promotions'][0]['code']);
        $this->assertSame(1, $promotion->refresh()->used_count);
        $this->assertSame(RedemptionStatus::Applied, PromotionRedemption::query()->sole()->status);
        $this->assertTrue(app(FolioService::class)->for($reservation)->total->equals(Money::of('1800000')));
    }

    public function test_cancelling_or_expiring_a_reservation_gives_the_use_back(): void
    {
        $type = $this->accommodationType(units: 3, price: '1000000.00');
        $promotion = $this->promotion(['usage_limit' => 1]);
        $customer = $this->customer();

        $reservation = $this->bookWithCode($type, 'SAVE10', $customer);
        $this->assertSame(1, $promotion->refresh()->used_count);

        try {
            $this->bookWithCode($type, 'SAVE10');
            $this->fail('A used-up code must be refused.');
        } catch (PromotionUnavailable $e) {
            $this->assertSame('Mã đã hết lượt sử dụng.', $e->getMessage());
        }

        app(ReservationService::class)->cancel($reservation, $customer, 'Đổi kế hoạch');
        $this->assertSame(0, $promotion->refresh()->used_count);
        $this->assertSame(RedemptionStatus::Released, PromotionRedemption::query()->sole()->status);
        $this->assertDatabaseHas('audit_logs', ['action' => 'promotion.redemption_released']);

        // The released use can be taken again; an unpaid hold that expires also gives it back.
        $held = app(ReservationService::class)->book($this->customer(), $type, $this->stay(10, 2), 2, 1, $this->guest(), PaymentMethod::VietQr, (string) Str::uuid(), promotionCode: 'SAVE10');
        $this->assertSame(1, $promotion->refresh()->used_count);
        $this->travel(3)->hours();
        app(ReservationService::class)->expireStaleHolds();
        $this->assertSame(0, $promotion->refresh()->used_count);
        $this->assertSame(RedemptionStatus::Released, PromotionRedemption::query()->where('redeemable_id', $held->id)->sole()->status);
    }

    public function test_per_customer_limit(): void
    {
        $type = $this->accommodationType(units: 5, price: '1000000.00');
        $this->promotion(['per_customer_limit' => 1]);
        $customer = $this->customer();

        $this->bookWithCode($type, 'SAVE10', $customer);

        $this->expectException(PromotionUnavailable::class);
        $this->expectExceptionMessage('Bạn đã dùng hết lượt cho mã này.');
        $this->bookWithCode($type, 'SAVE10', $customer);
    }

    public function test_automatic_promotion_applies_without_a_code(): void
    {
        $type = $this->accommodationType(price: '1000000.00');
        $this->promotion(['code' => null, 'discount_type' => DiscountType::Fixed, 'discount_value' => '100000.00', 'channels' => [PromotionChannel::Stay->value]]);

        $reservation = $this->bookWithCode($type, null);

        $this->assertSame('1900000.00', $reservation->total);
        $this->assertSame(1, PromotionRedemption::query()->count());
    }

    public function test_stay_checkout_applies_code_in_summary_and_books_the_discounted_total(): void
    {
        $branch = $this->branch();
        $type = $this->accommodationType($branch, units: 2, price: '800000.00');
        $this->promotion(['code' => 'CAMPE10']);
        $this->actingAs(User::factory()->create(['phone' => '0912345678']));
        $today = now('Asia/Ho_Chi_Minh')->startOfDay();
        $params = ['type' => $type->id, 'check_in' => $today->copy()->addDays(10)->toDateString(), 'check_out' => $today->copy()->addDays(12)->toDateString(), 'guests' => 2, 'quantity' => 1];

        Livewire::test(StayCheckout::class, ['branch' => $branch, 'params' => $params])
            ->set('promoInput', 'nope')
            ->call('applyPromo')
            ->assertHasErrors('promoInput')
            ->assertSet('promoCode', '')
            ->set('promoInput', 'campe10')
            ->call('applyPromo')
            ->assertHasNoErrors('promoInput')
            ->assertSet('promoCode', 'CAMPE10')
            ->assertSee('−160.000 ₫')
            ->assertSee('1.440.000 ₫')
            ->set('paymentMethod', 'pay_at_branch')
            ->call('confirm');

        $this->assertSame('1440000.00', Reservation::query()->sole()->total);
    }

    // ------------------------------------------------------------ online orders

    public function test_online_order_with_code_and_rejection_releases_the_use(): void
    {
        $branch = $this->branch();
        $m = $this->menuProduct($branch);
        $promotion = $this->promotion(['code' => 'DRINK', 'discount_type' => DiscountType::Fixed, 'discount_value' => '20000.00', 'channels' => [PromotionChannel::OnlineOrder->value]]);
        $lines = [new CartLine('a', $m['product']->id, $m['large'], [$m['iced']], 2)]; // 100,000

        $order = app(OrderService::class)->place($this->customer(), $branch, $lines,
            new CheckoutDetails('Minh', '0987654321', null, OrderType::Pickup), PaymentMethod::PayAtBranch, 'k1', promotionCode: 'drink');

        $this->assertSame('20000.00', $order->discount_total);
        $this->assertSame('80000.00', $order->total);
        $this->assertSame(1, $promotion->refresh()->used_count);

        app(OrderService::class)->transition(User::factory()->staff($branch)->create(), $order, OrderStatus::Rejected, 'Hết nguyên liệu');
        $this->assertSame(0, $promotion->refresh()->used_count);
    }

    public function test_order_checkout_shows_and_places_the_discount(): void
    {
        $branch = $this->branch();
        $m = $this->menuProduct($branch);
        $this->promotion(['code' => 'DRINK', 'discount_type' => DiscountType::Fixed, 'discount_value' => '20000.00']);
        $this->actingAs(User::factory()->create(['phone' => '0912345678']));

        Livewire::test(MenuBoard::class, ['branch' => $branch])
            ->call('configure', $m['product']->id)->set('variantId', $m['large'])->set('quantity', 2)->call('add');

        Livewire::test(OrderCheckout::class, ['branch' => $branch])
            ->set('promoInput', 'DRINK')
            ->call('applyPromo')
            ->assertSet('promoCode', 'DRINK')
            ->assertSee('80.000 ₫')
            ->call('placeOrder');

        $this->assertSame('80000.00', Order::query()->sole()->total);
    }

    // ------------------------------------------------------------ POS

    public function test_pos_sale_applies_code_by_phone_and_refuses_a_stale_screen_figure(): void
    {
        $branch = $this->branch();
        $m = $this->menuProduct($branch);
        $staff = User::factory()->staff($branch)->create();
        $promotion = $this->promotion(['code' => 'QUAY', 'discount_type' => DiscountType::Fixed, 'discount_value' => '15000.00', 'per_customer_limit' => 1, 'channels' => [PromotionChannel::Pos->value]]);
        $lines = [new CartLine('a', $m['product']->id, $m['large'], [$m['iced'], $m['shot']], 2)]; // 120,000
        $sale = fn (string $key, ?int $expected, ?string $phone = '0912 345 678') => new PosSale(
            type: OrderType::Takeaway, method: PaymentMethod::Cash, idempotencyKey: $key, expectedSubtotal: 120000,
            customerPhone: $phone, tendered: Money::of('200000'), promotionCode: 'QUAY', expectedPromotionDiscount: $expected,
        );

        $preview = app(PosOrderService::class)->previewPromotion($staff, $branch, $lines, 'quay', '0912345678');
        $this->assertSame('15000.00', $preview->discount->toDecimal());

        try {
            app(PosOrderService::class)->checkout($staff, $branch, $lines, $sale('k-stale', 0));
            $this->fail('A promotion figure that differs from the screen must be refused.');
        } catch (PosPriceChanged) {
        }

        $order = app(PosOrderService::class)->checkout($staff, $branch, $lines, $sale('k-ok', 15000));
        $this->assertSame('105000.00', $order->total);
        $this->assertSame(1, $promotion->refresh()->used_count);

        // Same phone, written differently (+84): one use per customer.
        $this->expectException(PromotionUnavailable::class);
        app(PosOrderService::class)->checkout($staff, $branch, $lines, $sale('k-again', 15000, '+84 912 345 678'));
    }

    public function test_pos_code_with_per_customer_limit_needs_a_phone(): void
    {
        $branch = $this->branch();
        $m = $this->menuProduct($branch);
        $this->promotion(['code' => 'QUAY', 'per_customer_limit' => 1]);

        $preview = app(PosOrderService::class)->previewPromotion(User::factory()->staff($branch)->create(), $branch,
            [new CartLine('a', $m['product']->id, $m['large'], [$m['iced']], 1)], 'QUAY', null);

        $this->assertSame('Nhập số điện thoại khách (hoặc chọn lưu trú) để dùng mã này.', $preview->codeError);
    }

    public function test_cancelling_a_paid_pos_sale_refunds_and_releases_the_use(): void
    {
        $branch = $this->branch();
        $m = $this->menuProduct($branch);
        $manager = User::factory()->branchAdmin($branch)->create();
        $promotion = $this->promotion(['code' => 'QUAY', 'discount_type' => DiscountType::Fixed, 'discount_value' => '10000.00']);
        $lines = [new CartLine('a', $m['product']->id, $m['large'], [$m['iced']], 1)]; // 50,000

        $order = app(PosOrderService::class)->checkout($manager, $branch, $lines, new PosSale(
            type: OrderType::Takeaway, method: PaymentMethod::Cash, idempotencyKey: 'k', expectedSubtotal: 50000,
            tendered: Money::of('50000'), promotionCode: 'QUAY', expectedPromotionDiscount: 10000,
        ));
        $this->assertSame('40000.00', $order->total);

        app(PosOrderService::class)->cancel($manager, $order, 'Khách đổi ý');

        $this->assertSame(0, $promotion->refresh()->used_count);
        $this->assertSame(RedemptionStatus::Released, PromotionRedemption::query()->sole()->status);
    }
}
