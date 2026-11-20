<?php

declare(strict_types=1);

namespace App\Data;

use App\Enums\Content\HomepageLayout;
use App\Models\Branch;

/** Which homepage to render, for which branch, and whether the configured choice had to fall back. */
final readonly class ResolvedHomepage
{
    public function __construct(
        public HomepageLayout $layout,
        public HomepageConfig $config,
        public ?Branch $branch = null,
        public bool $fellBack = false,
    ) {}
}
