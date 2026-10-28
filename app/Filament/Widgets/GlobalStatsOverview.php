<?php

declare(strict_types=1);

namespace App\Filament\Widgets;

use App\Data\DateRange;
use App\Enums\User\Permission;
use App\Services\Reporting\DashboardService;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class GlobalStatsOverview extends StatsOverviewWidget
{
    protected static bool $isDiscovered = false;

    protected ?string $heading = 'Last 30 days — all branches';

    protected ?string $description = 'Gross sales = booked value of committed reservations and orders. Revenue = payments captured minus refunds.';

    public static function canView(): bool
    {
        return (bool) auth()->user()?->hasPermission(Permission::ReportsGlobal);
    }

    protected function getStats(): array
    {
        $summary = app(DashboardService::class)->summary(auth()->user(), DateRange::lastDays(30));

        return [
            Stat::make('Active branches', $summary['active_branches'])->icon('heroicon-o-map-pin'),
            Stat::make('Reservations', number_format($summary['reservations']))->icon('heroicon-o-home-modern'),
            Stat::make('Orders', number_format($summary['orders']))->icon('heroicon-o-shopping-bag'),
            Stat::make('Gross sales', $summary['gross_sales']->format())->icon('heroicon-o-chart-bar'),
            Stat::make('Recognized revenue', $summary['recognized_revenue']->format())->icon('heroicon-o-banknotes')->color('success'),
        ];
    }
}
