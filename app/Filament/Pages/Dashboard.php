<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Filament\Widgets\ActivityTrendChart;
use App\Filament\Widgets\BranchPerformanceWidget;
use App\Filament\Widgets\BranchTodayOverview;
use App\Filament\Widgets\GlobalStatsOverview;
use App\Filament\Widgets\PendingActionsOverview;
use App\Filament\Widgets\RecentAuditWidget;
use App\Filament\Widgets\UpcomingArrivalsWidget;
use Filament\Pages\Dashboard as BaseDashboard;

/** One dashboard; each widget decides visibility from the viewer's permissions. */
class Dashboard extends BaseDashboard
{
    public static function getNavigationLabel(): string
    {
        return 'Tổng quan';
    }

    public function getTitle(): string
    {
        $user = auth()->user();

        return $user?->isSuperAdmin() ? 'Tổng quan hệ thống Campe' : ($user?->primaryBranch()?->name ?? 'Tổng quan');
    }

    public function getWidgets(): array
    {
        return [
            BranchTodayOverview::class,
            GlobalStatsOverview::class,
            PendingActionsOverview::class,
            ActivityTrendChart::class,
            UpcomingArrivalsWidget::class,
            BranchPerformanceWidget::class,
            RecentAuditWidget::class,
        ];
    }

    public function getColumns(): int|array
    {
        return ['default' => 1, 'lg' => 2];
    }
}
