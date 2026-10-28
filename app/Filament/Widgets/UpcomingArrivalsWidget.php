<?php

declare(strict_types=1);

namespace App\Filament\Widgets;

use App\Enums\User\Permission;
use App\Services\Reporting\BranchReportingService;
use Filament\Widgets\Widget;

class UpcomingArrivalsWidget extends Widget
{
    protected static bool $isDiscovered = false;

    protected string $view = 'filament.widgets.upcoming-arrivals';

    public static function canView(): bool
    {
        $user = auth()->user();

        return $user !== null && $user->role->isBranchScoped() && $user->hasPermission(Permission::ReservationsView) && $user->primaryBranch() !== null;
    }

    protected function getViewData(): array
    {
        return ['arrivals' => app(BranchReportingService::class)->upcomingArrivals(auth()->user()->primaryBranch())];
    }
}
