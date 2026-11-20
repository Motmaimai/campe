<?php

declare(strict_types=1);

namespace App\Enums\Content;

/** The homepage actually rendered after resolving HomepageMode against live data. */
enum HomepageLayout: string
{
    case Single = 'single';
    case Multi = 'multi';
    case Empty = 'empty';
}
