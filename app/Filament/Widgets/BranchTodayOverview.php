<?php

declare(strict_types=1);

namespace App\Filament\Widgets;

use App\Enums\User\Permission;
use App\Services\Reporting\BranchReportingService;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/** Today at the viewer's branch (Branch Admin & Staff). Sales are shown only with branch-report permission. */
class BranchTodayOverview extends StatsOverviewWidget
{
    protected static bool $isDiscovered = false;

    protected ?string $pollingInterval = '30s';

    public static function canView(): bool
    {
        $user = auth()->user();

        return $user !== null && $user->role->isBranchScoped() && $user->primaryBranch() !== null;
    }

    protected function getHeading(): ?string
    {
        return 'Today at '.auth()->user()->primaryBranch()?->name;
    }

    protected function getStats(): array
    {
        $user = auth()->user();
        $today = app(BranchReportingService::class)->today($user->primaryBranch());

        $stats = [
            Stat::make('Awaiting confirmation', $today['awaiting_confirmation'])->icon('heroicon-o-bell-alert')->color($today['awaiting_confirmation'] > 0 ? 'warning' : 'gray'),
            Stat::make('In preparation', $today['preparing'])->icon('heroicon-o-fire'),
            Stat::make('Ready for pickup', $today['ready'])->icon('heroicon-o-check-badge')->color($today['ready'] > 0 ? 'success' : 'gray'),
            Stat::make('Arrivals today', $today['arrivals'])->icon('heroicon-o-arrow-down-on-square'),
            Stat::make('Departures today', $today['departures'])->icon('heroicon-o-arrow-up-on-square'),
            Stat::make('Occupancy tonight', $today['occupancy_percent'] === null ? '—' : $today['occupancy_percent'].'%')
                ->description("{$today['occupied_units']} of {$today['sellable_units']} units")->icon('heroicon-o-home-modern'),
        ];

        if ($user->hasPermission(Permission::ReportsBranch)) {
            $stats[] = Stat::make('Orders today', $today['orders_today'])->icon('heroicon-o-shopping-bag');
            $stats[] = Stat::make('Drink sales today', $today['sales_today']->format())->icon('heroicon-o-banknotes')->color('success');
        }

        return $stats;
    }
}
