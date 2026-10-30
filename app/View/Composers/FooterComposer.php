<?php

declare(strict_types=1);

namespace App\View\Composers;

use App\Services\Branch\ProvinceService;
use Illuminate\View\View;

/** Supplies the footer's destination list (cached, public data). */
final class FooterComposer
{
    public function __construct(private readonly ProvinceService $provinces) {}

    public function compose(View $view): void
    {
        $view->with('provinces', $this->provinces->withBranches());
    }
}
