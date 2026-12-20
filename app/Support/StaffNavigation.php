<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\User\Permission;
use App\Models\User;

/**
 * Sidebar of the Staff Operations Portal, grouped by module and filtered by
 * permission. Stays (booking → check-in → check-out) are one entry; drinks
 * (POS + orders) another. Badge keys are filled by StaffLayoutComposer.
 */
final class StaffNavigation
{
    /**
     * @return list<array{label: string|null, items: list<array{label: string, route: string, icon: string, active: list<string>, badge: string|null}>}>
     */
    public static function groups(User $user): array
    {
        $groups = [
            [null, [
                ['Tổng quan', 'staff.dashboard', 'heroicon-o-squares-2x2', ['staff.dashboard'], null, null],
                [$user->hasPermission(Permission::StaffManage) ? 'Ca làm & bảng công' : 'Ca làm & chấm công', 'staff.attendance', 'heroicon-o-clock', ['staff.attendance*'], null, null],
                ['Hiệu suất & hoa hồng', 'staff.performance', 'heroicon-o-trophy', ['staff.performance'], null, null],
            ]],
            ['Lưu trú', [
                ['Đặt chỗ', 'staff.reservations', 'heroicon-o-calendar-days', ['staff.reservations*', 'staff.check-in', 'staff.check-out', 'staff.handovers.*'], Permission::ReservationsView, 'stays'],
            ]],
            ['Đồ uống', [
                ['Bán hàng (POS)', 'staff.pos', 'heroicon-o-calculator', ['staff.pos'], Permission::PosOperate, null],
                ['Đơn hàng', 'staff.orders', 'heroicon-o-receipt-percent', ['staff.orders', 'staff.orders.*'], Permission::OrdersView, 'orders'],
            ]],
            ['Tổng hợp', [
                ['Hóa đơn', 'staff.receipts', 'heroicon-o-document-text', ['staff.receipts'], Permission::OrdersView, null],
                ['Giao dịch SePay', 'staff.sepay', 'heroicon-o-arrows-right-left', ['staff.sepay'], Permission::SepayTransactionsView, null],
                ['Báo cáo', 'staff.reports', 'heroicon-o-chart-bar', ['staff.reports'], Permission::ReservationsView, null],
            ]],
        ];

        $out = [];
        foreach ($groups as [$label, $items]) {
            $visible = array_values(array_map(
                fn (array $i) => ['label' => $i[0], 'route' => $i[1], 'icon' => $i[2], 'active' => $i[3], 'badge' => $i[5]],
                array_filter($items, fn (array $i) => $i[4] === null || $user->hasPermission($i[4])),
            ));
            if ($visible !== []) {
                $out[] = ['label' => $label, 'items' => $visible];
            }
        }

        return $out;
    }

    /** Flat list (compact POS menu). @return list<array{label: string, route: string, icon: string, active: list<string>, badge: string|null}> */
    public static function items(User $user): array
    {
        return array_merge(...array_map(fn (array $g) => $g['items'], self::groups($user)));
    }
}
