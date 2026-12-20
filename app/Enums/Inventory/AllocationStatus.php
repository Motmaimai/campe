<?php

declare(strict_types=1);

namespace App\Enums\Inventory;

/**
 *   held ─► consumed ─► returned  (cancelled after preparing, ingredients unused)
 *     │         └────► wasted    (cancelled after preparing, drink thrown away)
 *     └──► released               (cancelled before preparing)
 */
enum AllocationStatus: string
{
    case Held = 'held';
    case Consumed = 'consumed';
    case Released = 'released';
    case Returned = 'returned';
    case Wasted = 'wasted';
}
