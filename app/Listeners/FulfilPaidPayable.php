<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Events\PaymentSucceeded;
use App\Models\Order;
use App\Models\Reservation;
use App\Services\Order\OrderService;
use App\Services\Reservation\ReservationService;

/** Runs synchronously inside the payment transaction so fulfilment is atomic with capture. */
final class FulfilPaidPayable
{
    public function __construct(
        private readonly ReservationService $reservations,
        private readonly OrderService $orders,
    ) {}

    public function handle(PaymentSucceeded $event): void
    {
        $payable = $event->payment->payable;

        match (true) {
            $payable instanceof Reservation => $this->reservations->handlePaymentSucceeded($payable),
            $payable instanceof Order => $this->orders->handlePaymentSucceeded($payable),
            default => null,
        };
    }
}
