<?php

declare(strict_types=1);

namespace App\Services\Pos;

use App\Data\CartLine;
use App\Data\PosSale;
use App\Data\PromotionQuote;
use App\Enums\Order\OrderChannel;
use App\Enums\Order\OrderStatus;
use App\Enums\Order\OrderType;
use App\Enums\Payment\PaymentMethod;
use App\Enums\Payment\PaymentPurpose;
use App\Enums\Payment\PaymentStatus;
use App\Enums\Promotion\PromotionChannel;
use App\Enums\Reservation\ReservationStatus;
use App\Enums\User\Permission;
use App\Exceptions\Domain\InvalidOrder;
use App\Exceptions\Domain\InvalidStateTransition;
use App\Exceptions\Domain\MenuItemUnavailable;
use App\Exceptions\Domain\PaymentException;
use App\Exceptions\Domain\PosPriceChanged;
use App\Models\Branch;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Order\OrderPricingService;
use App\Services\Order\OrderService;
use App\Services\Payment\PaymentGatewayManager;
use App\Services\Payment\PaymentService;
use App\Services\Payment\RefundService;
use App\Services\Promotion\PromotionService;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * Branch POS: counter sales rung up by staff. Orchestrates the existing
 * services — OrderPricingService (prices), OrderService (persist +
 * lifecycle), PaymentService (capture), RefundService — and adds only the
 * counter rules: cash tendered, staff discount, charge to an in-house stay.
 *
 * @see docs/POS.md
 */
final class PosOrderService
{
    public function __construct(
        private readonly OrderPricingService $pricing,
        private readonly OrderService $orders,
        private readonly PaymentService $payments,
        private readonly PaymentGatewayManager $gateways,
        private readonly RefundService $refunds,
        private readonly AuditLogger $audit,
        private readonly PromotionService $promotions,
    ) {}

    /** Throw unless $staff may run the POS of $branch. */
    public function authorize(User $staff, Branch|int $branch): void
    {
        if (! $staff->hasPermission(Permission::PosOperate) || ! $staff->canAccessBranch($branch)) {
            throw new AuthorizationException('Bạn không có quyền bán hàng tại chi nhánh này.');
        }
    }

    /**
     * Payment methods the counter may take for $branch.
     *
     * @return list<PaymentMethod>
     */
    public function methods(): array
    {
        $methods = [PaymentMethod::Cash];

        if ($this->gateways->isAvailable(PaymentMethod::VietQr)) {
            $methods[] = PaymentMethod::VietQr;
        }

        $methods[] = PaymentMethod::ChargeToStay;

        return $methods;
    }

    /**
     * Ring up a sale. Safe to repeat with the same idempotency key (double
     * click, reconnect): the first order is returned, never a second one.
     *
     * @param  list<CartLine>  $lines
     */
    public function checkout(User $staff, Branch $branch, array $lines, PosSale $sale): Order
    {
        $this->authorize($staff, $branch);

        if ($existing = $this->existing($staff, $sale->idempotencyKey)) {
            return $existing;
        }

        $this->validate($staff, $lines, $sale);

        try {
            return DB::transaction(fn (): Order => $this->checkoutWithinTransaction($staff, $branch, $lines, $sale));
        } catch (UniqueConstraintViolationException $e) {
            return $this->existing($staff, $sale->idempotencyKey) ?? throw $e;
        }
    }

    /** @param list<CartLine> $lines */
    private function checkoutWithinTransaction(User $staff, Branch $branch, array $lines, PosSale $sale): Order
    {
        if ($existing = $this->existing($staff, $sale->idempotencyKey)) {
            return $existing;
        }

        $priced = $this->pricing->price($branch, $lines);

        if ($priced->hasProblems()) {
            throw new MenuItemUnavailable('Một số món vừa hết hoặc ngừng bán: '.implode('; ', array_map(fn (string $m) => __($m), $priced->problems)));
        }

        if (! $priced->subtotal->equals(Money::of($sale->expectedSubtotal, $priced->subtotal->currency))) {
            throw new PosPriceChanged('Giá món vừa được cập nhật ('.$priced->subtotal->format().'). Vui lòng kiểm tra lại giỏ hàng.');
        }

        $stay = null;
        if ($sale->method === PaymentMethod::ChargeToStay) {
            $stay = Reservation::query()->lockForUpdate()->whereKey($sale->reservationId)
                ->where('branch_id', $branch->id)->where('status', ReservationStatus::CheckedIn)->first()
                ?? throw new PaymentException('Chỉ ghi vào hóa đơn lưu trú của khách đang lưu trú tại chi nhánh này.');
        }

        // Promotions are re-evaluated under lock; the screen's figure only detects a change.
        $promotionContext = $this->promotions->contextForCart(PromotionChannel::Pos, $branch->id, $priced, $stay?->user_id, $sale->customerPhone);
        $promotion = $this->promotions->apply($promotionContext, $sale->promotionCode);

        if ($sale->expectedPromotionDiscount !== null
            && ! $promotion->discount->equals(Money::of($sale->expectedPromotionDiscount, $priced->subtotal->currency))) {
            throw new PosPriceChanged('Ưu đãi vừa thay đổi (giảm '.$promotion->discount->format().'). Vui lòng kiểm tra lại giỏ hàng.');
        }

        $manual = $sale->discount ?? Money::zero($priced->subtotal->currency);
        $discount = $promotion->discount->plus($manual);

        if (! $manual->isZero() && ! $priced->subtotal->greaterThan($discount)) {
            throw new InvalidOrder('Giảm giá phải nhỏ hơn tổng tiền hàng.');
        }

        $priced = $priced->withDiscount($discount);

        if ($sale->method === PaymentMethod::Cash && ($sale->tendered === null || $priced->total->greaterThan($sale->tendered))) {
            throw new PaymentException('Khách đưa chưa đủ tiền ('.$priced->total->format().').');
        }

        $dueBy = $sale->method === PaymentMethod::VietQr
            ? now()->addMinutes($this->gateways->orderPaymentWindowMinutes(PaymentMethod::VietQr))
            : null;

        $order = $this->orders->createCounterOrder(
            $staff, $branch, $priced, $sale, $stay,
            $sale->method === PaymentMethod::ChargeToStay ? OrderStatus::Pending : OrderStatus::AwaitingPayment,
            $dueBy,
        );

        $this->promotions->record($promotion, $promotionContext, $order);

        if (! $manual->isZero()) {
            $this->audit->log('pos.discount_applied', $order, [
                'amount' => $manual->toDecimal(),
                'reason' => mb_substr((string) $sale->discountReason, 0, 255),
            ], $staff);
        }

        match ($sale->method) {
            PaymentMethod::Cash => $this->collectCash($staff, $order, $sale->tendered),
            PaymentMethod::VietQr => $this->payments->createFor($order, PaymentMethod::VietQr, $dueBy),
            PaymentMethod::ChargeToStay => $this->orders->releaseCounterOrder($staff, $order),
            default => throw new PaymentException('Phương thức thanh toán không hợp lệ tại quầy.'),
        };

        return $order->refresh();
    }

    /**
     * What a typed code (and any automatic promotion) takes off the current
     * cart, for the counter screen. Nothing is reserved until checkout.
     *
     * @param  list<CartLine>  $lines
     */
    public function previewPromotion(User $staff, Branch $branch, array $lines, ?string $code, ?string $customerPhone, ?int $reservationId = null): PromotionQuote
    {
        $this->authorize($staff, $branch);
        $priced = $this->pricing->price($branch, $lines);
        $userId = $reservationId !== null
            ? Reservation::query()->whereKey($reservationId)->where('branch_id', $branch->id)->where('status', ReservationStatus::CheckedIn)->value('user_id')
            : null;

        return $this->promotions->quote(
            $this->promotions->contextForCart(PromotionChannel::Pos, $branch->id, $priced, $userId, $customerPhone),
            $code,
        );
    }

    /** Cash is in the drawer: record it as captured right away (the sale is paid). */
    private function collectCash(User $staff, Order $order, Money $tendered): void
    {
        $payment = $this->payments->createFor($order, PaymentMethod::Cash, null, $order->totalMoney(), PaymentPurpose::Desk);
        $payment->forceFill(['tendered_amount' => $tendered->toDecimal()])->save();

        $this->payments->markSucceeded($payment, null, $staff);

        $this->audit->log('pos.cash_collected', $payment, [
            'order' => $order->code,
            'amount' => $payment->amount,
            'tendered' => $tendered->toDecimal(),
        ], $staff);
    }

    /**
     * A Branch Admin confirms by hand that the VietQR transfer for a counter
     * sale arrived (when SePay is not connected). Opening the QR never does.
     */
    /**
     * With a screenshot: any desk staff with payments.collect_desk. Without
     * one: only payments.record_offline (manager reconciling the account).
     */
    public function confirmTransfer(User $staff, Order $order, ?UploadedFile $proof = null): Order
    {
        $this->authorize($staff, $order->branch_id);

        $payment = $order->payments()->where('method', PaymentMethod::VietQr)->where('status', PaymentStatus::Pending)->first();

        if ($payment === null) {
            // A repeated click after the transfer was already confirmed is a no-op.
            if ($order->payments()->where('method', PaymentMethod::VietQr)->whereIn('status', PaymentStatus::capturedCases())->exists()) {
                return $order->refresh();
            }

            throw new PaymentException('Đơn này không có giao dịch chuyển khoản đang chờ.');
        }

        $this->payments->confirmTransferWithProof($staff, $payment, $proof);

        return $order->refresh();
    }

    public function pendingTransferHasCustomerProof(Order $order): bool
    {
        $payment = $order->payments->first(fn (Payment $payment) => $payment->method === PaymentMethod::VietQr
            && $payment->status === PaymentStatus::Pending);

        return $payment !== null && $this->payments->hasCustomerTransferProof($payment);
    }

    public function confirmQrCash(User $staff, Order $order): void
    {
        $this->authorize($staff, $order->branch_id);
        if (! $staff->hasPermission(Permission::PaymentsCollectDesk)) {
            throw new AuthorizationException('Bạn không có quyền thu tiền mặt.');
        }

        DB::transaction(function () use ($staff, $order): void {
            $order = Order::query()->lockForUpdate()->findOrFail($order->id);
            if ($order->qr_service_location_id === null || $order->payment_method !== PaymentMethod::Cash
                || in_array($order->status, [OrderStatus::Cancelled, OrderStatus::Rejected], true)) {
                throw new PaymentException('Đơn này không nhận thanh toán tiền mặt qua QR.');
            }

            $payment = $order->payments()->where('method', PaymentMethod::Cash)->lockForUpdate()->firstOrFail();
            if ($payment->status === PaymentStatus::Succeeded) {
                return;
            }

            $this->payments->markSucceeded($payment, recordedBy: $staff);
            $this->audit->log('payment.qr_cash_received', $payment, ['amount' => $payment->amount], $staff);
        });
    }

    /**
     * Cancel a counter sale. Unpaid: staff with orders.process. Already paid:
     * also needs refunds.create — the money is refunded and recorded first.
     * Refund and stock are separate: $prepared says whether an order whose
     * ingredients were already issued was made (waste) or not (back to stock).
     */
    public function cancel(User $staff, Order $order, string $reason, ?bool $prepared = null): Order
    {
        $this->authorize($staff, $order->branch_id);

        if (blank($reason)) {
            throw new InvalidOrder('Vui lòng nhập lý do hủy.');
        }

        return DB::transaction(function () use ($staff, $order, $reason, $prepared): Order {
            $order = Order::query()->lockForUpdate()->findOrFail($order->id);

            if (! $order->status->canTransitionTo(OrderStatus::Cancelled)) {
                throw InvalidStateTransition::between('order', $order->status, OrderStatus::Cancelled);
            }

            $captured = $order->payments()->whereIn('status', [PaymentStatus::Succeeded, PaymentStatus::PartiallyRefunded])->get();

            if ($captured->isNotEmpty() && ! $staff->hasPermission(Permission::RefundsCreate)) {
                throw new AuthorizationException('Đơn đã thu tiền — cần Quản lý chi nhánh hủy và hoàn tiền.');
            }

            foreach ($captured as $payment) {
                /** @var Payment $payment */
                $this->refunds->refund($staff, $payment, $payment->netCapturedMoney()->toDecimal(), 'Hủy đơn tại quầy: '.$reason);
            }

            return $this->orders->transition($staff, $order, OrderStatus::Cancelled, $reason, $prepared);
        });
    }

    /** Advance a counter order one step (Xác nhận → Pha chế → Sẵn sàng → Hoàn thành). */
    public function advance(User $staff, Order $order): Order
    {
        $this->authorize($staff, $order->branch_id);
        $next = $order->status->nextFulfilmentStep() ?? throw new InvalidOrder('Đơn này không còn bước tiếp theo.');

        return $this->orders->transition($staff, $order, $next);
    }

    /**
     * Orders for the POS history screen: this branch, newest first, paged by
     * the caller. Never the whole history.
     *
     * @return Builder<Order>
     */
    public function historyQuery(User $staff, Branch $branch, string $tab = 'open', ?string $search = null, ?string $date = null, ?int $staffId = null, ?OrderChannel $channel = null): Builder
    {
        $this->authorize($staff, $branch);

        return Order::query()
            ->where('branch_id', $branch->id)
            ->with(['createdBy:id,name', 'payments' => fn ($q) => $q->select('id', 'payable_type', 'payable_id', 'method', 'status', 'amount', 'tendered_amount')])
            ->withCount('items')
            ->when($tab === 'open', fn (Builder $q) => $q->whereIn('status', [OrderStatus::AwaitingPayment, ...OrderStatus::openCases()]))
            ->when($tab === 'completed', fn (Builder $q) => $q->where('status', OrderStatus::Completed))
            ->when($tab === 'cancelled', fn (Builder $q) => $q->whereIn('status', [OrderStatus::Cancelled, OrderStatus::Rejected]))
            ->when($channel !== null, fn (Builder $q) => $q->where('channel', $channel))
            ->when(filled($search), fn (Builder $q) => $q->where(fn (Builder $w) => $w
                ->where('code', 'like', '%'.mb_strtoupper(trim((string) $search)).'%')
                ->orWhere('customer_phone', 'like', '%'.trim((string) $search).'%')))
            ->when(filled($date), fn (Builder $q) => $q->whereBetween('created_at', [
                CarbonImmutable::parse((string) $date, $branch->timezone)->startOfDay()->utc(),
                CarbonImmutable::parse((string) $date, $branch->timezone)->endOfDay()->utc(),
            ]))
            ->when($staffId !== null, fn (Builder $q) => $q->where('created_by', $staffId))
            ->latest('id');
    }

    /** Checked-in guests of the branch, for "charge to stay". @return Collection<int, Reservation> */
    public function inHouseStays(User $staff, Branch $branch): Collection
    {
        $this->authorize($staff, $branch);

        return Reservation::query()
            ->where('branch_id', $branch->id)
            ->where('status', ReservationStatus::CheckedIn)
            ->with('units:id,name')
            ->orderBy('guest_name')
            ->limit(100)
            ->get(['id', 'code', 'guest_name', 'branch_id']);
    }

    /** @param list<CartLine> $lines */
    private function validate(User $staff, array $lines, PosSale $sale): void
    {
        if ($lines === []) {
            throw new InvalidOrder('Giỏ hàng đang trống.');
        }

        if (! in_array($sale->type, OrderType::posCases(), true)) {
            throw new InvalidOrder('Hình thức phục vụ không hợp lệ.');
        }

        if ($sale->type->requiresLocation() && blank($sale->location)) {
            throw new InvalidOrder('Vui lòng nhập số bàn / khu vực phục vụ.');
        }

        if (! in_array($sale->method, $this->methods(), true)) {
            throw new PaymentException('Phương thức thanh toán này hiện không khả dụng tại quầy.');
        }

        if ($sale->method === PaymentMethod::ChargeToStay && $sale->reservationId === null) {
            throw new PaymentException('Chọn khách đang lưu trú để ghi vào hóa đơn lưu trú.');
        }

        if ($sale->discount !== null && ! $sale->discount->isZero()) {
            if (! $staff->hasPermission(Permission::PosDiscount)) {
                throw new AuthorizationException('Bạn không có quyền giảm giá.');
            }

            if ($sale->discount->isNegative() || blank($sale->discountReason)) {
                throw new InvalidOrder('Giảm giá cần số tiền hợp lệ và lý do.');
            }
        }
    }

    private function existing(User $staff, string $key): ?Order
    {
        return Order::query()->where('created_by', $staff->id)->where('idempotency_key', $key)->first();
    }
}
