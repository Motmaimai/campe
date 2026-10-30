<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Order\OrderService;
use Illuminate\Console\Command;
use Symfony\Component\Console\Attribute\AsCommand;

#[AsCommand(name: 'orders:expire-unpaid', description: 'Cancel online orders whose payment window has passed')]
final class ExpireUnpaidOrders extends Command
{
    public function handle(OrderService $orders): int
    {
        $count = $orders->expireUnpaid();
        $this->info("Cancelled {$count} unpaid order(s).");

        return self::SUCCESS;
    }
}
