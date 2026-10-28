<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\Order\OrderStatus;
use App\Enums\Order\OrderType;
use App\Enums\Payment\PaymentMethod;
use App\Models\Branch;
use App\Models\Order;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * Raw order rows for read-side tests. Order placement must go through OrderService.
 *
 * @extends Factory<Order>
 */
class OrderFactory extends Factory
{
    public function definition(): array
    {
        return [
            'code' => 'D'.Str::upper(Str::random(7)),
            'branch_id' => Branch::factory(),
            'user_id' => User::factory(),
            'type' => OrderType::Pickup,
            'status' => OrderStatus::Pending,
            'payment_method' => PaymentMethod::PayAtBranch,
            'customer_name' => fake()->name(),
            'customer_phone' => '0912345678',
            'currency' => 'VND',
            'subtotal' => '90000.00',
            'discount_total' => '0.00',
            'tax_total' => '0.00',
            'total' => '90000.00',
            'idempotency_key' => (string) Str::uuid(),
        ];
    }
}
