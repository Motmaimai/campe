<?php

declare(strict_types=1);

namespace App\Services\Stay;

use App\Data\Folio;
use App\Enums\Order\OrderStatus;
use App\Enums\Payment\BalanceStatus;
use App\Enums\Payment\PaymentMethod;
use App\Enums\Payment\PaymentStatus;
use App\Models\Order;
use App\Models\Reservation;
use App\Support\Money;

/**
 * Computes a stay's folio from the database. Nothing here is stored: totals
 * are always derived from reservation prices, order snapshots and captured
 * payments, so they cannot drift.
 */
final class FolioService
{
    public function for(Reservation $reservation): Folio
    {
        $reservation->loadMissing(['orders.items.modifiers', 'payments.refunds', 'nightsBreakdown']);
        $currency = $reservation->currency;

        $active = $reservation->orders->reject(fn (Order $o) => in_array($o->status, [OrderStatus::Cancelled, OrderStatus::Rejected], true));
        $charged = $active->filter(fn (Order $o) => $o->payment_method === PaymentMethod::ChargeToStay)->values();
        $separate = $active->reject(fn (Order $o) => $o->payment_method === PaymentMethod::ChargeToStay)->values();

        $ordersTotal = $charged->reduce(fn (Money $sum, Order $o) => $sum->plus($o->totalMoney()), Money::zero($currency));
        $room = $reservation->totalMoney();
        $total = $room->plus($ordersTotal);

        $paid = Money::zero($currency);
        $anyRefund = false;
        foreach ($reservation->payments as $payment) {
            if (in_array($payment->status, PaymentStatus::capturedCases(), true)) {
                $paid = $paid->plus($payment->netCapturedMoney());
                $anyRefund = $anyRefund || ! $payment->refundedMoney()->isZero();
            }
        }

        $balance = $total->minus($paid);
        if ($balance->isNegative()) {
            $balance = Money::zero($currency);
        }

        return new Folio(
            reservation: $reservation,
            roomTotal: $room,
            chargedOrders: $charged,
            ordersTotal: $ordersTotal,
            total: $total,
            paid: $paid,
            balance: $balance,
            status: BalanceStatus::fromAmounts($total, $paid, $anyRefund),
            separateOrders: $separate,
        );
    }

    /** Payment standing of a single order (orders charged to a stay follow the stay's folio). */
    public function orderStatus(Order $order): BalanceStatus
    {
        if ($order->payment_method === PaymentMethod::ChargeToStay && $order->reservation !== null) {
            return $this->for($order->reservation)->status;
        }

        $order->loadMissing('payments.refunds');
        $paid = Money::zero($order->currency);
        $anyRefund = false;
        foreach ($order->payments as $payment) {
            if (in_array($payment->status, PaymentStatus::capturedCases(), true)) {
                $paid = $paid->plus($payment->netCapturedMoney());
                $anyRefund = $anyRefund || ! $payment->refundedMoney()->isZero();
            }
        }

        return BalanceStatus::fromAmounts($order->totalMoney(), $paid, $anyRefund);
    }
}
