<?php

declare(strict_types=1);

namespace App\Enums\Inventory;

enum AllocationStatus: string
{
    case Held = 'held';
    case Consumed = 'consumed';
    case Released = 'released';
}
