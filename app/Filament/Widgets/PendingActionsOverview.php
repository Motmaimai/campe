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

    protected ?string $heading = 'Cần xử lý';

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
            $stat('Đơn chờ xác nhận', $pending['orders_awaiting_confirmation'], 'heroicon-o-bell-alert'),
            $stat('Giữ chỗ chờ thanh toán', $pending['reservations_awaiting_payment'], 'heroicon-o-clock'),
            $stat('Chuyển khoản cần đối soát (ngân hàng / VietQR)', $pending['bank_transfers_to_reconcile'], 'heroicon-o-building-library'),
            $stat('Đánh giá chờ duyệt', $pending['reviews_to_moderate'], 'heroicon-o-chat-bubble-left-right'),
        ];
    }
}
