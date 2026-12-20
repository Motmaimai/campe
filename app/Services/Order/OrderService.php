<?php

declare(strict_types=1);

namespace App\Services\Order;

use App\Data\CartLine;
use App\Data\CheckoutDetails;
use App\Data\PosSale;
use App\Data\PricedCart;
use App\Data\PricedLine;
use App\Enums\Notification\ActivityEvent;
use App\Enums\Order\OrderChannel;
use App\Enums\Order\OrderStatus;
use App\Enums\Order\OrderType;
use App\Enums\Payment\PaymentMethod;
use App\Enums\Payment\PaymentStatus;
use App\Enums\Promotion\PromotionChannel;
use App\Enums\Reservation\ReservationStatus;
use App\Enums\User\Permission;
use App\Events\ActivityOccurred;
use App\Exceptions\Domain\BranchNotAcceptingBusiness;
use App\Exceptions\Domain\InvalidOrder;
use App\Exceptions\Domain\InvalidStateTransition;
use App\Exceptions\Domain\MenuItemUnavailable;
use App\Exceptions\Domain\PaymentException;
use App\Models\Branch;
use App\Models\ModifierOption;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderItemModifier;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Inventory\FoodInventory;
use App\Services\Payment\PaymentGatewayManager;
use App\Services\Payment\PaymentService;
use App\Services\Promotion\PromotionService;
use App\Support\CodeGenerator;
use Carbon\CarbonInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

final class OrderService
{
    /** Timestamp column set when entering a status. */
    private const STATUS_TIMESTAMPS = [
        'confirmed' => 'confirmed_at',
        'preparing' => 'preparing_at',
        'ready' => 'ready_at',
        'completed' => 'completed_at',
        'cancelled' => 'cancelled_at',
        'rejected' => 'cancelled_at',
    ];

    public function __construct(
        private readonly OrderPricingService $pricing,
        private readonly QrOrderingService $qrOrdering,
        private readonly PaymentService $payments,
        private readonly PaymentGatewayManager $gateways,
        private readonly AuditLogger $audit,
        private readonly FoodInventory $inventory,
        private readonly PromotionService $promotions,
    ) {}

    /**
     * Place an order from cart lines. Every price is recomputed here; any
     * unavailable line aborts the order so the customer can review their cart.
     *
     * @param  list<CartLine>  $lines
     */
    public function place(
        ?User $customer,
        Branch $branch,
        array $lines,
        CheckoutDetails $details,
        PaymentMethod $method,
        string $idempotencyKey,
        ?string $guestHash = null,
        ?string $promotionCode = null,
    ): Order {
        if ($customer === null && ($guestHash === null || $details->qrToken === null
            || ! in_array($method, $this->guestQrMethods(), true))) {
            throw new InvalidOrder('Đơn khách vãng lai cần mã QR hợp lệ và phương thức thanh toán tại chỗ.');
        }
        try {
            return DB::transaction(fn (): Order => $this->placeWithinTransaction($customer, $branch, $lines, $details, $method, $idempotencyKey, $guestHash, $promotionCode));
        } catch (UniqueConstraintViolationException $e) {
            return Order::query()
                ->when($customer, fn ($q) => $q->where('user_id', $customer->id)->where('idempotency_key', $idempotencyKey),
                    fn ($q) => $q->where('guest_checkout_hash', $guestHash))
                ->firstOr(fn () => throw $e);
        }
    }

    /** @param list<CartLine> $lines */
    private function placeWithinTransaction(
        ?User $customer,
        Branch $branch,
        array $lines,
        CheckoutDetails $details,
        PaymentMethod $method,
        string $idempotencyKey,
        ?string $guestHash,
        ?string $promotionCode,
    ): Order {
        $existing = $customer ? Order::query()->where('user_id', $customer->id)->where('idempotency_key', $idempotencyKey)->first()
            : Order::query()->where('guest_checkout_hash', $guestHash)->first();

        if ($existing !== null) {
            return $existing;
        }

        $branch = Branch::query()->findOrFail($branch->id);
        $qr = null;
        if ($details->qrToken !== null) {
            $qr = $this->qrOrdering->resolve($details->qrToken, locking: true);
            if ($qr->branch_id !== $branch->id) {
                throw new InvalidOrder('Mã QR không thuộc điểm đến này.');
            }
            $qrStay = $customer ? $this->qrOrdering->requireStay($customer, $qr, locking: true) : null;
            if (! $customer) {
                $this->qrOrdering->requireGuestRoom($qr, locking: true);
            }
            $details = new CheckoutDetails(
                $details->name, $details->phone, $details->email, $qr->orderType(),
                $qr->label(), $details->notes, $qrStay?->id,
            );
        }

        if (! $branch->isOrderable()) {
            throw new BranchNotAcceptingBusiness("{$branch->name} is not taking online orders right now.");
        }

        if ($details->type === OrderType::SiteDelivery && ! $branch->offers_site_delivery) {
            throw new InvalidOrder('This branch does not deliver to tents/cabins.');
        }

        $stay = null;
        if ($details->reservationId !== null) {
            $stay = Reservation::query()->with('units')->whereKey($details->reservationId)
                ->where('user_id', $customer->id)->where('branch_id', $branch->id)
                ->whereIn('status', [ReservationStatus::Confirmed, ReservationStatus::CheckedIn])
                ->first();

            if ($stay === null) {
                throw new InvalidOrder('Không tìm thấy lượt lưu trú hợp lệ của bạn tại điểm đến này.');
            }
        }

        if ($method === PaymentMethod::ChargeToStay && $stay?->status !== ReservationStatus::CheckedIn) {
            throw new PaymentException('Chỉ có thể ghi vào hóa đơn lưu trú khi bạn đang lưu trú (đã nhận phòng).');
        }

        if ($details->type === OrderType::SiteDelivery && blank($details->location) && $stay?->units->isNotEmpty()) {
            $details = new CheckoutDetails($details->name, $details->phone, $details->email, $details->type, $stay->units->pluck('name')->join(', '), $details->notes, $details->reservationId);
        }

        if ($details->type->requiresLocation() && blank($details->location)) {
            throw new InvalidOrder($details->type === OrderType::DineIn ? 'Please tell us your table.' : 'Please tell us your tent or cabin.');
        }

        if ($lines === []) {
            throw new InvalidOrder('Your cart is empty.');
        }

        $allowedMethods = $qr === null ? $this->availableMethods() : $this->qrMethods();
        if ($method !== PaymentMethod::ChargeToStay && ! in_array($method, $allowedMethods, true)) {
            throw new PaymentException('This payment method is not available.');
        }

        $priced = $this->pricing->price($branch, $lines);

        if ($priced->hasProblems()) {
            throw new MenuItemUnavailable('Some items in your cart changed or are unavailable. Please review your cart.');
        }

        $promotionContext = $this->promotions->contextForCart(PromotionChannel::OnlineOrder, $branch->id, $priced, $customer?->id, $customer !== null ? $details->phone : null);
        $promotion = $this->promotions->apply($promotionContext, $promotionCode);
        $priced = $priced->withDiscount($promotion->discount);

        $online = $method->requiresPrepayment();
        $dueBy = $online ? now()->addMinutes($this->gateways->orderPaymentWindowMinutes($method)) : null;

        $order = new Order;
        $order->forceFill([
            'code' => CodeGenerator::unique(Order::class, 'D'),
            'branch_id' => $branch->id,
            'user_id' => $customer?->id,
            'guest_checkout_hash' => $customer === null ? $guestHash : null,
            'reservation_id' => $stay?->id,
            'qr_service_location_id' => $qr?->id,
            'type' => $details->type,
            'status' => $online ? OrderStatus::AwaitingPayment : OrderStatus::Pending,
            'payment_method' => $method,
            'customer_name' => $details->name,
            'customer_phone' => $details->phone,
            'customer_email' => $details->email,
            'delivery_location' => $details->type->requiresLocation() ? $details->location : null,
            'notes' => $details->notes,
            'currency' => $priced->total->currency,
            'subtotal' => $priced->subtotal->toDecimal(),
            'discount_total' => $priced->discount->toDecimal(),
            'tax_total' => $priced->includedTax->toDecimal(),
            'total' => $priced->total->toDecimal(),
            'payment_due_by' => $dueBy,
            'idempotency_key' => $idempotencyKey,
        ])->save();

        foreach ($priced->lines as $line) {
            $this->snapshotLine($order, $line);
        }

        $this->promotions->record($promotion, $promotionContext, $order);
        $this->inventory->reserve($order);
        if ($method !== PaymentMethod::ChargeToStay) {
            $this->payments->createFor($order, $method, $dueBy);
        }

        if ($order->status === OrderStatus::Pending) {
            ActivityOccurred::dispatch(ActivityEvent::OrderCreated, $order);
        }

        return $order;
    }

    /**
     * Staff/admin move an order through its lifecycle. $prepared only matters
     * when cancelling an order whose ingredients were already issued: true =
     * the drink was made and thrown away (waste), false = ingredients unused
     * (back to stock), null = unknown (treated as waste).
     */
    public function transition(User $actor, Order $order, OrderStatus $to, ?string $reason = null, ?bool $prepared = null): Order
    {
        if (! $actor->hasPermission(Permission::OrdersProcess) || ! $actor->canAccessBranch($order->branch_id)) {
            throw new AuthorizationException('You may not update orders for this branch.');
        }

        if (in_array($to, [OrderStatus::Cancelled, OrderStatus::Rejected], true) && blank($reason)) {
            throw new InvalidOrder('Please give a reason.');
        }

        return DB::transaction(function () use ($actor, $order, $to, $reason, $prepared): Order {
            $order = Order::query()->lockForUpdate()->findOrFail($order->id);

            if ($order->status === OrderStatus::AwaitingPayment && $to !== OrderStatus::Cancelled) {
                throw new InvalidStateTransition('This order has not been paid yet.');
            }

            $this->apply($order, $to, $actor, $reason, $prepared);

            if (in_array($to, [OrderStatus::Cancelled, OrderStatus::Rejected], true)) {
                $this->payments->closePendingFor($order);
                $this->audit->log("order.{$to->value}", $order, ['reason' => $reason], $actor);
            }

            return $order;
        });
    }

    public function cancelByCustomer(User $customer, Order $order, ?string $reason = null): Order
    {
        if ($order->user_id !== $customer->id) {
            throw new AuthorizationException('You may not cancel this order.');
        }

        return DB::transaction(function () use ($customer, $order, $reason): Order {
            $order = Order::query()->lockForUpdate()->findOrFail($order->id);

            if (! $order->status->customerCanCancel()) {
                throw new InvalidStateTransition('This order is already being handled by the branch and can no longer be cancelled online.');
            }

            $this->apply($order, OrderStatus::Cancelled, $customer, $reason ?? 'Cancelled by customer');
            $this->payments->closePendingFor($order);

            return $order;
        });
    }

    /**
     * Persist a counter (POS) sale already priced and validated by
     * PosOrderService. Runs inside the caller's transaction.
     */
    public function createCounterOrder(
        User $staff,
        Branch $branch,
        PricedCart $priced,
        PosSale $sale,
        ?Reservation $stay,
        OrderStatus $status,
        ?CarbonInterface $dueBy,
    ): Order {
        $order = new Order;
        $order->forceFill([
            'code' => CodeGenerator::unique(Order::class, 'D'),
            'branch_id' => $branch->id,
            'user_id' => $stay?->user_id,
            'created_by' => $staff->id,
            'channel' => OrderChannel::Pos,
            'reservation_id' => $stay?->id,
            'type' => $sale->type,
            'status' => $status,
            'payment_method' => $sale->method,
            'customer_name' => $sale->customerName ?: ($stay?->guest_name ?? 'Khách lẻ'),
            'customer_phone' => $sale->customerPhone ?? '',
            'customer_email' => null,
            'delivery_location' => $sale->type->requiresLocation() ? $sale->location : null,
            'notes' => $sale->notes,
            'currency' => $priced->total->currency,
            'subtotal' => $priced->subtotal->toDecimal(),
            'discount_total' => $priced->discount->toDecimal(),
            'tax_total' => $priced->includedTax->toDecimal(),
            'total' => $priced->total->toDecimal(),
            'payment_due_by' => $dueBy,
            'idempotency_key' => $sale->idempotencyKey,
        ])->save();

        foreach ($priced->lines as $line) {
            $this->snapshotLine($order, $line);
        }

        $this->inventory->reserve($order);

        return $order;
    }

    /** A counter sale with nothing left to collect (charged to a stay) goes straight to the bar. */
    public function releaseCounterOrder(User $staff, Order $order): void
    {
        if ($order->status === OrderStatus::Pending) {
            ActivityOccurred::dispatch(ActivityEvent::OrderCreated, $order);
            $this->apply($order, OrderStatus::Confirmed, $staff);
        }
    }

    /** Online payment captured: release the order to the branch queue. */
    public function handlePaymentSucceeded(Order $order): void
    {
        $order = Order::query()->lockForUpdate()->findOrFail($order->id);

        if ($order->status === OrderStatus::AwaitingPayment) {
            $this->apply($order, OrderStatus::Pending);

            // Staff rang it up themselves: a paid counter sale is already accepted.
            if ($order->channel === OrderChannel::Pos) {
                $this->apply($order, OrderStatus::Confirmed);
            }

            return;
        }

        if (in_array($order->status, [OrderStatus::Cancelled, OrderStatus::Rejected], true)) {
            $this->audit->log('order.paid_but_cancelled', $order, ['note' => 'Payment captured for a cancelled order; refund required.']);
        }
    }

    /**
     * Methods offered for drink orders: pay at the counter, VietQR (confirmed
     * by SePay or by a Branch Admin within a short window), or a prepaid method
     * whose provider confirms automatically. Plain bank transfer is not offered.
     *
     * @return list<PaymentMethod>
     */
    public function availableMethods(): array
    {
        return array_values(array_filter(
            $this->gateways->availableMethods(),
            fn (PaymentMethod $m): bool => ! $m->requiresPrepayment()
                || $m === PaymentMethod::VietQr // without SePay, a Branch Admin confirms the transfer
                || $this->gateways->confirmsAutomatically($m),
        ));
    }

    /** @return list<PaymentMethod> */
    public function qrMethods(): array
    {
        return array_map(
            fn (PaymentMethod $method): PaymentMethod => $method === PaymentMethod::PayAtBranch ? PaymentMethod::Cash : $method,
            $this->availableMethods(),
        );
    }

    public function guestQrMethods(): array
    {
        return array_values(array_filter($this->qrMethods(), fn (PaymentMethod $method) => in_array($method, [PaymentMethod::Cash, PaymentMethod::VietQr], true)));
    }

    /** Start a new online payment attempt after a failure, within the payment window. */
    public function retryPayment(User $customer, Order $order): Payment
    {
        if ($order->user_id !== $customer->id) {
            throw new AuthorizationException('You may not pay for this order.');
        }

        return DB::transaction(function () use ($order): Payment {
            $order = Order::query()->lockForUpdate()->findOrFail($order->id);

            if ($order->status !== OrderStatus::AwaitingPayment || ! $order->payment_due_by?->isFuture()) {
                throw new PaymentException('This order can no longer be paid online.');
            }

            $pending = $order->payments()->where('status', PaymentStatus::Pending)->first();

            return $pending ?? $this->payments->createFor($order, $order->payment_method, $order->payment_due_by);
        });
    }

    /** Cancel online orders whose payment window elapsed. */
    public function expireUnpaid(): int
    {
        $ids = Order::query()
            ->where('status', OrderStatus::AwaitingPayment)
            ->where('payment_due_by', '<=', now())
            ->pluck('id');

        $count = 0;

        foreach ($ids as $id) {
            DB::transaction(function () use ($id, &$count): void {
                $order = Order::query()->lockForUpdate()->find($id);

                if ($order?->status === OrderStatus::AwaitingPayment && $order->payment_due_by?->isPast()) {
                    $this->apply($order, OrderStatus::Cancelled, null, 'Payment not completed in time');
                    $this->payments->closePendingFor($order, PaymentStatus::Expired);
                    $count++;
                }
            });
        }

        return $count;
    }

    private function apply(Order $order, OrderStatus $to, ?User $actor = null, ?string $reason = null, ?bool $prepared = null): void
    {
        if (! $order->status->canTransitionTo($to)) {
            throw InvalidStateTransition::between('order', $order->status, $to);
        }

        $attributes = ['status' => $to];

        if (isset(self::STATUS_TIMESTAMPS[$to->value])) {
            $attributes[self::STATUS_TIMESTAMPS[$to->value]] = now();
        }

        if (in_array($to, [OrderStatus::Cancelled, OrderStatus::Rejected], true)) {
            $attributes['cancelled_by'] = $actor?->id;
            $attributes['cancellation_reason'] = $reason ? mb_substr($reason, 0, 255) : null;
        }

        $this->inventory->transition($order, $to, $actor, $prepared);
        $order->forceFill($attributes)->save();

        if (in_array($to, [OrderStatus::Cancelled, OrderStatus::Rejected], true)) {
            $this->promotions->release($order, $to->value);
        }

        $event = match ($to) {
            OrderStatus::Pending => ActivityEvent::OrderCreated, // paid online: now in the branch queue
            OrderStatus::Confirmed => ActivityEvent::OrderConfirmed,
            OrderStatus::Preparing => ActivityEvent::OrderPreparing,
            OrderStatus::Ready => ActivityEvent::OrderReady,
            OrderStatus::Completed => ActivityEvent::OrderCompleted,
            OrderStatus::Cancelled, OrderStatus::Rejected => ActivityEvent::OrderCancelled,
            default => null,
        };

        if ($event !== null) {
            ActivityOccurred::dispatch($event, $order);
        }
    }

    private function snapshotLine(Order $order, PricedLine $line): void
    {
        $item = new OrderItem;
        $item->forceFill([
            'order_id' => $order->id,
            'product_id' => $line->product->id,
            'product_variant_id' => $line->variant->id,
            'product_name' => $line->product->name,
            'variant_name' => $line->variant->name,
            'sku' => $line->variant->sku,
            'unit_price' => $line->unitPrice->toDecimal(),
            'quantity' => $line->line->quantity,
            'line_total' => $line->lineTotal->toDecimal(),
            'note' => $line->line->note ? mb_substr($line->line->note, 0, 255) : null,
        ])->save();

        $line->options->each(function (ModifierOption $option) use ($item, $line): void {
            $modifier = new OrderItemModifier;
            $modifier->forceFill([
                'order_item_id' => $item->id,
                'modifier_option_id' => $option->id,
                'group_name' => $line->product->modifierGroups->firstWhere('id', $option->modifier_group_id)?->name ?? '',
                'option_name' => $option->name,
                'price_delta' => $option->price_delta,
            ])->save();
        });
    }
}
