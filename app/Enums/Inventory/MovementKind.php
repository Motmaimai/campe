<?php

declare(strict_types=1);

namespace App\Enums\Inventory;

enum MovementKind: string
{
    case Receipt = 'receipt';
    case Sale = 'sale';
    case Waste = 'waste';
    case Stocktake = 'stocktake';
}
