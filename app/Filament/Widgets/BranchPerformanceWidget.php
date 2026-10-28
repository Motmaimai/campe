<?php

declare(strict_types=1);

namespace App\Filament\Widgets;

use App\Data\DateRange;
use App\Enums\User\Permission;
use App\Services\Reporting\DashboardService;
use Filament\Widgets\Widget;

class BranchPerformanceWidget extends Widget
{
    protected static bool $isDiscovered = false;

    protected string $view = 'filament.widgets.branch-performance';

    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        return (bool) auth()->user()?->hasPermission(Permission::ReportsGlobal);
    }

    protected function getViewData(): array
    {
        $range = DateRange::lastDays(30);

        return [
            'range' => $range,
            'rows' => app(DashboardService::class)->branchComparison(auth()->user(), $range),
        ];
    }
}
