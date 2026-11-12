<?php

declare(strict_types=1);

namespace App\Filament\Widgets;

use App\Enums\User\Permission;
use App\Services\Reporting\DashboardService;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class PendingActionsOverview extends StatsOverviewWidget
{
    protected static bool $isDiscovered = false;

    protected ?string $heading = 'Needs attention';

    protected ?string $pollingInterval = '30s';

    public static function canView(): bool
    {
        return (bool) auth()->user()?->hasPermission(Permission::ReportsBranch);
    }

    protected function getStats(): array
    {
        $pending = app(DashboardService::class)->pendingActions(auth()->user());

        $stat = fn (string $label, int $value, string $icon) => Stat::make($label, $value)->icon($icon)->color($value > 0 ? 'warning' : 'gray');

        return [
            $stat('Orders awaiting confirmation', $pending['orders_awaiting_confirmation'], 'heroicon-o-bell-alert'),
            $stat('Holds awaiting payment', $pending['reservations_awaiting_payment'], 'heroicon-o-clock'),
            $stat('Transfers to reconcile (bank / VietQR)', $pending['bank_transfers_to_reconcile'], 'heroicon-o-building-library'),
            $stat('Reviews to moderate', $pending['reviews_to_moderate'], 'heroicon-o-chat-bubble-left-right'),
        ];
    }
}
