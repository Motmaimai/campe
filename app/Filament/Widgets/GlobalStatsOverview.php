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

    protected ?string $heading = '30 ngày qua — tất cả chi nhánh';

    protected ?string $description = 'Doanh số = giá trị đặt chỗ và đơn hàng đã chốt. Doanh thu = tiền đã thu trừ hoàn tiền.';

    public static function canView(): bool
    {
        return (bool) auth()->user()?->hasPermission(Permission::ReportsGlobal);
    }

    protected function getStats(): array
    {
        $summary = app(DashboardService::class)->summary(auth()->user(), DateRange::lastDays(30));

        return [
            Stat::make('Chi nhánh hoạt động', $summary['active_branches'])->icon('heroicon-o-map-pin'),
            Stat::make('Đặt chỗ', number_format($summary['reservations']))->icon('heroicon-o-home-modern'),
            Stat::make('Đơn hàng', number_format($summary['orders']))->icon('heroicon-o-shopping-bag'),
            Stat::make('Doanh số', $summary['gross_sales']->format())->icon('heroicon-o-chart-bar'),
            Stat::make('Doanh thu ghi nhận', $summary['recognized_revenue']->format())->icon('heroicon-o-banknotes')->color('success'),
        ];
    }
}
