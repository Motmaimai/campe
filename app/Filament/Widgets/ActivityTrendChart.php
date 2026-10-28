<?php

declare(strict_types=1);

namespace App\Filament\Widgets;

use App\Data\DateRange;
use App\Enums\User\Permission;
use App\Services\Reporting\DashboardService;
use Filament\Widgets\ChartWidget;

class ActivityTrendChart extends ChartWidget
{
    protected static bool $isDiscovered = false;

    protected ?string $heading = 'Reservations & orders — last 14 days';

    protected ?string $maxHeight = '260px';

    public static function canView(): bool
    {
        return (bool) auth()->user()?->hasPermission(Permission::ReportsBranch);
    }

    protected function getType(): string
    {
        return 'line';
    }

    protected function getData(): array
    {
        $trend = app(DashboardService::class)->dailyTrend(auth()->user(), DateRange::lastDays(14));

        return [
            'labels' => $trend['labels'],
            'datasets' => [
                ['label' => 'Reservations', 'data' => $trend['reservations'], 'borderColor' => '#2f5d46', 'backgroundColor' => 'rgba(47,93,70,.15)', 'tension' => .3],
                ['label' => 'Orders', 'data' => $trend['orders'], 'borderColor' => '#c8793f', 'backgroundColor' => 'rgba(200,121,63,.15)', 'tension' => .3],
            ],
        ];
    }
}
