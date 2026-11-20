<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\User\Permission;
use App\Models\User;

/** Sidebar of the Staff Operations Portal, filtered by the viewer's permissions. */
final class StaffNavigation
{
    /** @return list<array{label: string, route: string, icon: string, active: string}> */
    public static function items(User $user): array
    {
        $items = [
            ['Tổng quan', 'staff.dashboard', 'heroicon-o-squares-2x2', 'staff.dashboard', null],
            ['Bán hàng (POS)', 'staff.pos', 'heroicon-o-calculator', 'staff.pos', Permission::PosOperate],
            ['Đơn hàng', 'staff.orders', 'heroicon-o-receipt-percent', 'staff.orders*', Permission::OrdersView],
            ['Đặt chỗ', 'staff.reservations', 'heroicon-o-calendar-days', 'staff.reservations*', Permission::ReservationsView],
            ['Nhận phòng', 'staff.check-in', 'heroicon-o-arrow-right-end-on-rectangle', 'staff.check-in', Permission::ReservationsCheckIn],
            ['Trả phòng', 'staff.check-out', 'heroicon-o-arrow-left-start-on-rectangle', 'staff.check-out', Permission::ReservationsCheckIn],
            ['Hóa đơn', 'staff.receipts', 'heroicon-o-document-text', 'staff.receipts', Permission::OrdersView],
            ['Báo cáo', 'staff.reports', 'heroicon-o-chart-bar', 'staff.reports', Permission::ReservationsView],
        ];

        return array_values(array_map(
            fn (array $i) => ['label' => $i[0], 'route' => $i[1], 'icon' => $i[2], 'active' => $i[3]],
            array_filter($items, fn (array $i) => $i[4] === null || $user->hasPermission($i[4])),
        ));
    }
}
