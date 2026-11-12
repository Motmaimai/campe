<?php

declare(strict_types=1);

namespace App\Filament\Widgets;

use App\Enums\User\Permission;
use App\Models\Branch;
use App\Services\Reporting\BranchReportingService;
use App\Support\Money;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/**
 * Today at the front desk, for the viewer's branches (one branch for Branch
 * Admins and Staff, all active branches for Super Admins). Revenue is shown
 * only with a report permission. Every figure comes from the database.
 */
class BranchTodayOverview extends StatsOverviewWidget
{
    protected static bool $isDiscovered = false;

    protected ?string $pollingInterval = '30s';

    protected static ?int $sort = -10;

    public static function canView(): bool
    {
        return auth()->user()?->hasPermission(Permission::ReservationsView) ?? false;
    }

    protected function getHeading(): ?string
    {
        $user = auth()->user();

        return $user->isSuperAdmin() ? 'Hôm nay — tất cả chi nhánh' : 'Hôm nay tại '.$user->primaryBranch()?->name;
    }

    protected function getColumns(): int|array
    {
        return ['default' => 2, 'md' => 3, 'xl' => 5];
    }

    protected function getStats(): array
    {
        $user = auth()->user();
        $branches = $user->isSuperAdmin()
            ? Branch::query()->publiclyVisible()->get()
            : Branch::query()->whereIn('id', $user->accessibleBranchIds())->get();

        $reporting = app(BranchReportingService::class);
        $sum = ['reservations_today' => 0, 'arrivals' => 0, 'in_house' => 0, 'departures' => 0, 'awaiting_payment' => 0,
            'awaiting_confirmation' => 0, 'preparing' => 0, 'ready' => 0, 'completed_today' => 0];
        $revenue = Money::zero();

        foreach ($branches as $branch) {
            $today = $reporting->today($branch);
            foreach ($sum as $key => $value) {
                $sum[$key] = $value + (int) $today[$key];
            }
            $revenue = $revenue->plus($today['revenue_today']);
        }

        $warn = fn (int $n) => $n > 0 ? 'warning' : 'gray';

        $stats = [
            Stat::make('Đặt chỗ mới hôm nay', $sum['reservations_today'])->icon('heroicon-o-calendar-days'),
            Stat::make('Chờ nhận phòng', $sum['arrivals'])->icon('heroicon-o-key')->color($warn($sum['arrivals'])),
            Stat::make('Đang lưu trú', $sum['in_house'])->icon('heroicon-o-home-modern')->color('success'),
            Stat::make('Chờ trả phòng', $sum['departures'])->icon('heroicon-o-arrow-right-start-on-rectangle')->color($warn($sum['departures'])),
            Stat::make('Đặt chỗ chờ thanh toán', $sum['awaiting_payment'])->icon('heroicon-o-clock'),
            Stat::make('Đơn mới', $sum['awaiting_confirmation'])->icon('heroicon-o-bell-alert')->color($warn($sum['awaiting_confirmation'])),
            Stat::make('Đang chuẩn bị', $sum['preparing'])->icon('heroicon-o-fire'),
            Stat::make('Sẵn sàng phục vụ', $sum['ready'])->icon('heroicon-o-check-badge')->color($sum['ready'] > 0 ? 'success' : 'gray'),
            Stat::make('Đơn hoàn thành hôm nay', $sum['completed_today'])->icon('heroicon-o-check-circle'),
        ];

        if ($user->hasPermission(Permission::ReportsBranch)) {
            $stats[] = Stat::make('Doanh thu hôm nay', $revenue->format())->description('Tiền đã thu trừ hoàn tiền')->icon('heroicon-o-banknotes')->color('success');
        }

        return $stats;
    }
}
