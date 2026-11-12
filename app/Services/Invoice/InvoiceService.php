<?php

declare(strict_types=1);

namespace App\Services\Invoice;

use App\Enums\Invoice\InvoiceType;
use App\Enums\Order\OrderStatus;
use App\Enums\Payment\PaymentMethod;
use App\Enums\Payment\PaymentStatus;
use App\Enums\Reservation\ReservationStatus;
use App\Enums\Reservation\StayChargeKind;
use App\Enums\User\Permission;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\StayCharge;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Payment\PaymentGatewayManager;
use App\Services\Payment\PaymentService;
use App\Services\Stay\FolioService;
use App\Support\Money;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Issues service invoices (internal documents, not tax e-invoices) as
 * immutable snapshots of a stay folio or an order. Asking for the current
 * invoice re-issues one only when the amounts changed, so every download
 * reflects the server's figures and earlier versions stay on record.
 */
final class InvoiceService
{
    public function __construct(
        private readonly FolioService $folios,
        private readonly PaymentService $payments,
        private readonly PaymentGatewayManager $gateways,
        private readonly AuditLogger $audit,
    ) {}

    /** May this user see invoices of this reservation/order? */
    public function canView(User $user, Reservation|Order $payable): bool
    {
        return $payable->user_id === $user->id
            || ($user->hasPermission($payable instanceof Order ? Permission::OrdersView : Permission::ReservationsView) && $user->canAccessBranch($payable->branch_id));
    }

    /** The invoice matching the live figures, issuing a new version if needed. */
    public function current(Reservation|Order $payable, ?User $issuer = null): Invoice
    {
        if ($issuer !== null && ! $this->canView($issuer, $payable)) {
            throw new AuthorizationException('Bạn không có quyền xem hóa đơn này.');
        }

        $snapshot = $this->snapshot($payable);
        $latest = $payable->invoices()->where('type', $snapshot['type'])->latest('id')->first();

        if ($latest !== null
            && $latest->total === $snapshot['total']
            && $latest->paid_total === $snapshot['paid_total']
            && count($latest->lines) === count($snapshot['lines'])) {
            return $latest;
        }

        $staff = $issuer !== null && $issuer->id !== $payable->user_id ? $issuer : null;

        for ($attempt = 0; ; $attempt++) {
            try {
                return DB::transaction(function () use ($payable, $snapshot, $staff): Invoice {
                    $invoice = new Invoice;
                    $invoice->forceFill([
                        ...$snapshot,
                        'code' => $this->nextCode(),
                        'invoiceable_type' => $payable->getMorphClass(),
                        'invoiceable_id' => $payable->getKey(),
                        'branch_id' => $payable->branch_id,
                        'user_id' => $payable->user_id,
                        'issued_by' => $staff?->id,
                        'issued_at' => now(),
                    ])->save();

                    if ($staff !== null) {
                        $this->audit->log('invoice.issued', $invoice, ['code' => $invoice->code], $staff);
                    }

                    return $invoice;
                });
            } catch (UniqueConstraintViolationException $e) {
                if ($attempt >= 3) {
                    throw $e;
                }
            }
        }
    }

    /**
     * The VietQR payment for what an invoice still owes, if VietQR is offered
     * and the remaining amount can be paid that way.
     */
    public function paymentFor(Invoice $invoice): ?Payment
    {
        $payable = $invoice->invoiceable;
        $balance = $invoice->balanceMoney();

        if ($balance->isZero() || ! $this->gateways->isAvailable(PaymentMethod::VietQr) || $balance->minor % 100 !== 0) {
            return null;
        }

        if ($payable instanceof Order && $payable->payment_method === PaymentMethod::ChargeToStay) {
            return null; // paid together with the stay
        }

        if ($payable instanceof Reservation && $payable->status === ReservationStatus::PendingPayment) {
            return $payable->payments()->where('status', PaymentStatus::Pending)->where('method', PaymentMethod::VietQr)->first();
        }

        if ($payable instanceof Reservation && ! in_array($payable->status, [ReservationStatus::Confirmed, ReservationStatus::CheckedIn, ReservationStatus::CheckedOut], true)) {
            return null;
        }

        if ($payable instanceof Order && in_array($payable->status, [OrderStatus::Cancelled, OrderStatus::Rejected], true)) {
            return null;
        }

        return DB::transaction(fn () => $this->payments->openBalancePayment($payable, PaymentMethod::VietQr, $balance));
    }

    /** @return array<string, mixed> */
    private function snapshot(Reservation|Order $payable): array
    {
        return $payable instanceof Reservation ? $this->stayLines($payable) : $this->orderLines($payable);
    }

    /** @return array<string, mixed> */
    private function stayLines(Reservation $reservation): array
    {
        $reservation->loadMissing(['accommodationType', 'nightsBreakdown', 'payments']);
        $folio = $this->folios->for($reservation->fresh(['accommodationType', 'nightsBreakdown']));
        $lines = [];

        // Room: group consecutive nights with the same price.
        $groups = [];
        foreach ($reservation->nightsBreakdown->sortBy('date') as $night) {
            $key = (string) $night->unit_price;
            $last = array_key_last($groups);
            if ($last !== null && $groups[$last]['price'] === $key) {
                $groups[$last]['nights'][] = $night->date;
            } else {
                $groups[] = ['price' => $key, 'nights' => [$night->date]];
            }
        }
        foreach ($groups as $group) {
            $count = count($group['nights']);
            $first = $group['nights'][0];
            $lastNight = end($group['nights']);
            $range = $count === 1 ? 'đêm '.$first->format('d/m') : $count.' đêm '.$first->format('d/m').'–'.$lastNight->addDay()->format('d/m');
            $qty = $count * $reservation->quantity;
            $unit = Money::of($group['price']);
            $lines[] = $this->line('room', "{$reservation->accommodationType->name} · {$range}".($reservation->quantity > 1 ? " · {$reservation->quantity} chỗ" : ''), $qty, $unit, $unit->times($qty));
        }

        if ((float) $reservation->discount_total > 0) {
            $lines[] = $this->line('discount', 'Ưu đãi giá phòng', 1, Money::of($reservation->discount_total), Money::of($reservation->discount_total));
        }

        foreach ($folio->chargedOrders as $order) {
            foreach ($order->items as $item) {
                $lines[] = $this->itemLine($item, "Đơn {$order->code}");
            }
        }

        foreach ($folio->charges as $charge) {
            /** @var StayCharge $charge */
            $lines[] = $this->line($charge->kind === StayChargeKind::Discount ? 'discount' : 'charge', $charge->description, $charge->quantity, Money::of($charge->unit_price), $charge->amountMoney());
        }

        $sum = fn (string ...$groups) => array_reduce($lines, fn (Money $carry, array $l) => in_array($l['group'], $groups, true) ? $carry->plus(Money::of($l['amount'])) : $carry, Money::zero($reservation->currency));

        return [
            'type' => in_array($reservation->status, [ReservationStatus::CheckedIn, ReservationStatus::CheckedOut], true) ? InvoiceType::Checkout : InvoiceType::Booking,
            'customer_name' => $reservation->guest_name,
            'customer_phone' => $reservation->guest_phone,
            'customer_email' => $reservation->guest_email,
            'lines' => $lines,
            'currency' => $reservation->currency,
            'subtotal' => $sum('room', 'order')->toDecimal(),
            'surcharge_total' => $sum('charge')->toDecimal(),
            'discount_total' => $sum('discount')->toDecimal(),
            'total' => $folio->total->toDecimal(),
            'paid_total' => $folio->paid->toDecimal(),
            'balance_due' => $folio->balance->toDecimal(),
            'payment_methods' => $this->methods($reservation->payments->whereIn('status', PaymentStatus::capturedCases())->pluck('method')->all(), $reservation->payment_method),
        ];
    }

    /** @return array<string, mixed> */
    private function orderLines(Order $order): array
    {
        $order->loadMissing(['items.modifiers', 'payments.refunds', 'reservation']);
        $lines = $order->items->map(fn (OrderItem $item) => $this->itemLine($item))->all();
        $charged = $order->payment_method === PaymentMethod::ChargeToStay;
        $balance = $charged ? $order->totalMoney() : $this->payments->orderBalance($order);
        $paid = $charged ? Money::zero($order->currency) : $order->totalMoney()->minus($balance);

        return [
            'type' => InvoiceType::Order,
            'customer_name' => $order->customer_name,
            'customer_phone' => $order->customer_phone,
            'customer_email' => $order->customer_email,
            'lines' => $lines,
            'currency' => $order->currency,
            'subtotal' => $order->subtotal,
            'surcharge_total' => '0.00',
            'discount_total' => $order->discount_total,
            'total' => $order->total,
            'paid_total' => $paid->toDecimal(),
            'balance_due' => $balance->toDecimal(),
            'payment_methods' => $charged
                ? PaymentMethod::ChargeToStay->getLabel().($order->reservation ? ' '.$order->reservation->code : '')
                : $this->methods($order->payments->whereIn('status', PaymentStatus::capturedCases())->pluck('method')->all(), $order->payment_method),
        ];
    }

    /** @return array{group: string, description: string, quantity: int, unit_price: string, amount: string} */
    private function itemLine(OrderItem $item, ?string $suffix = null): array
    {
        $detail = collect([$item->variant_name])->merge($item->modifiers->pluck('option_name'))->filter()->join(', ');

        return $this->line('order', $item->product_name.($detail !== '' ? " ({$detail})" : '').($suffix ? " · {$suffix}" : ''), $item->quantity, Money::of($item->unit_price), Money::of($item->line_total));
    }

    /** @return array{group: string, description: string, quantity: int, unit_price: string, amount: string} */
    private function line(string $group, string $description, int $quantity, Money $unit, Money $amount): array
    {
        return ['group' => $group, 'description' => $description, 'quantity' => $quantity, 'unit_price' => $unit->toDecimal(), 'amount' => $amount->toDecimal()];
    }

    /** @param list<PaymentMethod> $captured */
    private function methods(array $captured, PaymentMethod $chosen): string
    {
        $labels = collect($captured)->map(fn (PaymentMethod $m) => $m->getLabel())->unique()->values();

        return $labels->isEmpty() ? $chosen->getLabel() : $labels->join(', ');
    }

    /** HD-2611-00001: per-month sequence. A clash is retried by current(). */
    private function nextCode(): string
    {
        $prefix = 'HD-'.now(config('campe.display_timezone'))->format('ym').'-';
        $last = Invoice::query()->where('code', 'like', $prefix.'%')->orderByDesc('code')->value('code');
        $next = $last === null ? 1 : ((int) substr((string) $last, strlen($prefix))) + 1;

        return $prefix.str_pad((string) $next, 5, '0', STR_PAD_LEFT);
    }
}
