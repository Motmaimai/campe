<?php

declare(strict_types=1);

namespace App\Filament\Resources\Reservations\Pages;

use App\Enums\Reservation\ReservationStatus;
use App\Filament\Resources\Reservations\ReservationResource;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

/** Tabs follow the front desk's day: arrivals, in-house, departures. */
class ListReservations extends ListRecords
{
    protected static string $resource = ReservationResource::class;

    public function getTabs(): array
    {
        $today = now(config('campe.display_timezone'))->toDateString();
        $count = fn (callable $scope) => $scope(ReservationResource::getEloquentQuery())->count() ?: null;

        $arriving = fn (Builder $query) => $query->where('status', ReservationStatus::Confirmed)->where('check_in', '<=', $today)->where('check_out', '>', $today);
        $departing = fn (Builder $query) => $query->where('status', ReservationStatus::CheckedIn)->where(fn (Builder $w) => $w->where('check_out', '<=', $today)->orWhereNotNull('checkout_requested_at'));
        $pending = fn (Builder $query) => $query->where('status', ReservationStatus::PendingPayment);

        return [
            'arriving' => Tab::make('Chờ nhận phòng')->icon('heroicon-m-key')->modifyQueryUsing($arriving)->badge($count($arriving))->badgeColor('warning'),
            'in_house' => Tab::make('Đang lưu trú')->modifyQueryUsing(fn (Builder $query) => $query->where('status', ReservationStatus::CheckedIn)->where('check_out', '>', $today)->whereNull('checkout_requested_at')),
            'departing' => Tab::make('Chờ trả phòng')->icon('heroicon-m-arrow-right-start-on-rectangle')->modifyQueryUsing($departing)->badge($count($departing))->badgeColor('warning'),
            'pending' => Tab::make('Chờ xác nhận / thanh toán')->modifyQueryUsing($pending)->badge($count($pending)),
            'upcoming' => Tab::make('Sắp tới')->modifyQueryUsing(fn (Builder $query) => $query->where('status', ReservationStatus::Confirmed)->where('check_in', '>', $today)),
            'completed' => Tab::make('Đã hoàn thành')->modifyQueryUsing(fn (Builder $query) => $query->where('status', ReservationStatus::CheckedOut)),
            'cancelled' => Tab::make('Đã hủy')->modifyQueryUsing(fn (Builder $query) => $query->whereIn('status', [ReservationStatus::Cancelled, ReservationStatus::Expired, ReservationStatus::NoShow])),
            'all' => Tab::make('Tất cả'),
        ];
    }
}
