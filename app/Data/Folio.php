<?php

declare(strict_types=1);

namespace App\Data;

use App\Enums\Payment\BalanceStatus;
use App\Models\Order;
use App\Models\Reservation;
use App\Models\StayCharge;
use App\Support\Money;
use Illuminate\Support\Collection;

/** What a stay costs and what is still owed: room + drink orders charged to the stay − captured payments. */
final readonly class Folio
{
    /**
     * @param  Collection<int, Order>  $chargedOrders  orders charged to the stay (not cancelled/rejected)
     * @param  Collection<int, Order>  $separateOrders  orders delivered to the stay but paid on their own
     */
    public function __construct(
        public Reservation $reservation,
        public Money $roomTotal,
        public Collection $chargedOrders,
        public Money $ordersTotal,
        public Money $total,
        public Money $paid,
        public Money $balance,
        public BalanceStatus $status,
        public Collection $separateOrders,
        /** @var Collection<int, StayCharge> active (not voided) surcharges and discounts */
        public Collection $charges,
        public Money $chargesTotal,
        public Money $discountsTotal,
    ) {}

    public function isSettled(): bool
    {
        return $this->balance->isZero();
    }

    /** Whole đồng still owed (VND has no minor unit in practice). */
    public function balanceDong(): int
    {
        return intdiv($this->balance->minor, 100);
    }
}
