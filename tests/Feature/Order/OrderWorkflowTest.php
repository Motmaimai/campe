<?php

declare(strict_types=1);

namespace Tests\Feature\Order;

use App\Data\CartLine;
use App\Data\CheckoutDetails;
use App\Enums\Order\OrderStatus;
use App\Enums\Order\OrderType;
use App\Enums\Payment\PaymentMethod;
use App\Exceptions\Domain\InvalidOrder;
use App\Exceptions\Domain\InvalidStateTransition;
use App\Exceptions\Domain\MenuItemUnavailable;
use App\Models\Branch;
use App\Models\BranchMenuItem;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\Order\OrderPricingService;
use App\Services\Order\OrderService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Concerns\BuildsCampeFixtures;
use Tests\TestCase;

final class OrderWorkflowTest extends TestCase
{
    use BuildsCampeFixtures;
    use RefreshDatabase;

    private function line(int $productId, int $variantId, array $options = [], int $qty = 1, ?string $note = null): CartLine
    {
        return new CartLine(Str::random(8), $productId, $variantId, $options, $qty, $note);
    }

    private function details(OrderType $type = OrderType::Pickup, ?string $location = null): CheckoutDetails
    {
        return new CheckoutDetails('Minh Tran', '0987654321', null, $type, $location);
    }

    private function place(Branch $branch, array $lines, ?User $customer = null, string $key = 'k1', PaymentMethod $method = PaymentMethod::PayAtBranch, ?CheckoutDetails $details = null): Order
    {
        return app(OrderService::class)->place($customer ?? $this->customer(), $branch, $lines, $details ?? $this->details(), $method, $key);
    }

    public function test_price_includes_variant_and_modifiers(): void
    {
        $branch = $this->branch();
        $m = $this->menuProduct($branch);

        $priced = app(OrderPricingService::class)->price($branch, [
            $this->line($m['product']->id, $m['large'], [$m['iced'], $m['shot'], $m['oat']], 2),
            $this->line($m['product']->id, $m['small'], [$m['hot']], 1),
        ]);

        $this->assertFalse($priced->hasProblems());
        // (50k + 10k + 12k) × 2 + 40k = 184k
        $this->assertSame('184000.00', $priced->total->toDecimal());
        $this->assertSame('72000.00', $priced->lines[0]->unitPrice->toDecimal());
    }

    public function test_modifier_rules_are_enforced(): void
    {
        $branch = $this->branch();
        $m = $this->menuProduct($branch);
        $pricing = app(OrderPricingService::class);

        $missingRequired = $pricing->price($branch, [$this->line($m['product']->id, $m['small'])]);
        $twoSingles = $pricing->price($branch, [$this->line($m['product']->id, $m['small'], [$m['iced'], $m['hot']])]);
        $foreignOption = $pricing->price($branch, [$this->line($m['product']->id, $m['small'], [$m['iced'], 999999])]);
        $foreignVariant = $pricing->price($branch, [$this->line($m['product']->id, ProductVariant::factory()->create()->id, [$m['iced']])]);

        $this->assertTrue($missingRequired->hasProblems());
        $this->assertTrue($twoSingles->hasProblems());
        $this->assertTrue($foreignOption->hasProblems());
        $this->assertTrue($foreignVariant->hasProblems());
    }

    public function test_order_is_priced_on_the_server_and_snapshotted(): void
    {
        $branch = $this->branch();
        $m = $this->menuProduct($branch);

        $order = $this->place($branch, [$this->line($m['product']->id, $m['large'], [$m['iced'], $m['shot']], 3, 'Less ice')]);

        $this->assertSame(OrderStatus::Pending, $order->status);
        $this->assertSame('180000.00', $order->total);

        // Menu changes later must not alter the historical order.
        $originalName = $m['product']->name;
        $m['product']->update(['name' => 'Renamed']);
        ProductVariant::find($m['large'])->update(['price' => '99000.00']);

        $item = $order->items()->with('modifiers')->sole();
        $this->assertSame($originalName, $item->product_name);
        $this->assertSame('Large', $item->variant_name);
        $this->assertSame('60000.00', $item->unit_price);
        $this->assertSame('Less ice', $item->note);
        $this->assertEqualsCanonicalizing(['Iced', 'Extra shot'], $item->modifiers->pluck('option_name')->all());
        $this->assertSame('180000.00', $order->fresh()->total);
    }

    public function test_unavailable_item_blocks_checkout(): void
    {
        $branch = $this->branch();
        $m = $this->menuProduct($branch);
        BranchMenuItem::query()->where('product_id', $m['product']->id)->update(['is_available' => false]);

        $this->expectException(MenuItemUnavailable::class);
        $this->place($branch, [$this->line($m['product']->id, $m['small'], [$m['iced']])]);
    }

    public function test_items_from_another_branch_menu_cannot_be_ordered(): void
    {
        $branchA = $this->branch();
        $branchB = $this->branch();
        $m = $this->menuProduct($branchA);

        $this->expectException(MenuItemUnavailable::class);
        $this->place($branchB, [$this->line($m['product']->id, $m['small'], [$m['iced']])]);
    }

    public function test_exclusive_product_of_another_branch_is_rejected_even_if_listed(): void
    {
        $branchA = $this->branch();
        $branchB = $this->branch();
        $m = $this->menuProduct($branchB);
        Product::query()->whereKey($m['product']->id)->update(['branch_id' => $branchA->id]);

        $priced = app(OrderPricingService::class)->price($branchB, [$this->line($m['product']->id, $m['small'], [$m['iced']])]);

        $this->assertTrue($priced->hasProblems());
    }

    public function test_duplicate_submission_creates_one_order(): void
    {
        $branch = $this->branch();
        $m = $this->menuProduct($branch);
        $customer = $this->customer();
        $lines = [$this->line($m['product']->id, $m['small'], [$m['iced']])];

        $a = $this->place($branch, $lines, $customer, 'same-key');
        $b = $this->place($branch, $lines, $customer, 'same-key');

        $this->assertTrue($a->is($b));
        $this->assertSame(1, Order::query()->count());
    }

    public function test_site_delivery_requires_branch_support_and_location(): void
    {
        $branch = $this->branch(['offers_site_delivery' => false]);
        $m = $this->menuProduct($branch);

        $this->expectException(InvalidOrder::class);
        $this->place($branch, [$this->line($m['product']->id, $m['small'], [$m['iced']])], details: $this->details(OrderType::SiteDelivery, 'Tent 4'));
    }

    public function test_staff_moves_order_through_fulfilment(): void
    {
        $branch = $this->branch();
        $m = $this->menuProduct($branch);
        $order = $this->place($branch, [$this->line($m['product']->id, $m['small'], [$m['iced']])]);
        $staff = User::factory()->staff($branch)->create();
        $service = app(OrderService::class);

        foreach ([OrderStatus::Confirmed, OrderStatus::Preparing, OrderStatus::Ready, OrderStatus::Completed] as $status) {
            $order = $service->transition($staff, $order, $status);
        }

        $this->assertSame(OrderStatus::Completed, $order->status);
        $this->assertNotNull($order->completed_at);

        $this->expectException(InvalidStateTransition::class);
        $service->transition($staff, $order, OrderStatus::Cancelled, 'too late');
    }

    public function test_skipping_steps_and_completing_cancelled_orders_is_rejected(): void
    {
        $branch = $this->branch();
        $m = $this->menuProduct($branch);
        $staff = User::factory()->staff($branch)->create();
        $service = app(OrderService::class);

        $order = $this->place($branch, [$this->line($m['product']->id, $m['small'], [$m['iced']])]);

        try {
            $service->transition($staff, $order, OrderStatus::Ready);
            $this->fail('Skipping states must be rejected.');
        } catch (InvalidStateTransition) {
        }

        $order = $service->transition($staff, $order, OrderStatus::Cancelled, 'Out of milk');

        $this->expectException(InvalidStateTransition::class);
        $service->transition($staff, $order, OrderStatus::Completed);
    }

    public function test_staff_of_another_branch_cannot_process_orders(): void
    {
        $branch = $this->branch();
        $m = $this->menuProduct($branch);
        $order = $this->place($branch, [$this->line($m['product']->id, $m['small'], [$m['iced']])]);

        $this->expectException(AuthorizationException::class);
        app(OrderService::class)->transition(User::factory()->staff()->create(), $order, OrderStatus::Confirmed);
    }

    public function test_customer_can_cancel_only_before_confirmation(): void
    {
        $branch = $this->branch();
        $m = $this->menuProduct($branch);
        $customer = $this->customer();
        $service = app(OrderService::class);

        $first = $this->place($branch, [$this->line($m['product']->id, $m['small'], [$m['iced']])], $customer, 'a');
        $this->assertSame(OrderStatus::Cancelled, $service->cancelByCustomer($customer, $first)->status);

        $second = $this->place($branch, [$this->line($m['product']->id, $m['small'], [$m['iced']])], $customer, 'b');
        $service->transition(User::factory()->staff($branch)->create(), $second, OrderStatus::Confirmed);

        $this->expectException(InvalidStateTransition::class);
        $service->cancelByCustomer($customer, $second->fresh());
    }

    public function test_online_order_waits_for_payment_and_expires_when_unpaid(): void
    {
        $branch = $this->branch();
        $m = $this->menuProduct($branch);
        $order = $this->place($branch, [$this->line($m['product']->id, $m['small'], [$m['iced']])], method: PaymentMethod::Online);

        $this->assertSame(OrderStatus::AwaitingPayment, $order->status);

        try {
            app(OrderService::class)->transition(User::factory()->staff($branch)->create(), $order, OrderStatus::Confirmed);
            $this->fail('Unpaid online orders must not be confirmed.');
        } catch (InvalidStateTransition) {
        }

        $this->travelTo($order->payment_due_by->addMinute());
        $this->assertSame(1, app(OrderService::class)->expireUnpaid());
        $this->assertSame(OrderStatus::Cancelled, $order->fresh()->status);
    }
}
