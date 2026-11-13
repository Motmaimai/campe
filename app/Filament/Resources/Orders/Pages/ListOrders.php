<?php

declare(strict_types=1);

namespace App\Filament\Resources\Orders\Pages;

use App\Enums\Order\OrderStatus;
use App\Filament\Resources\Orders\OrderResource;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListOrders extends ListRecords
{
    protected static string $resource = OrderResource::class;

    public function getTabs(): array
    {
        $count = fn (array $statuses) => OrderResource::getEloquentQuery()->whereIn('status', $statuses)->count() ?: null;

        return [
            'new' => Tab::make('Đơn mới')->modifyQueryUsing(fn (Builder $query) => $query->where('status', OrderStatus::Pending))
                ->badge($count([OrderStatus::Pending]))->badgeColor('warning'),
            'preparing' => Tab::make('Đang chuẩn bị')->modifyQueryUsing(fn (Builder $query) => $query->whereIn('status', [OrderStatus::Confirmed, OrderStatus::Preparing]))
                ->badge($count([OrderStatus::Confirmed, OrderStatus::Preparing])),
            'ready' => Tab::make('Sẵn sàng phục vụ')->modifyQueryUsing(fn (Builder $query) => $query->where('status', OrderStatus::Ready))
                ->badge($count([OrderStatus::Ready]))->badgeColor('success'),
            'unpaid' => Tab::make('Chờ thanh toán')->modifyQueryUsing(fn (Builder $query) => $query->where('status', OrderStatus::AwaitingPayment)),
            'completed' => Tab::make('Hoàn thành')->modifyQueryUsing(fn (Builder $query) => $query->where('status', OrderStatus::Completed)),
            'cancelled' => Tab::make('Đã hủy')->modifyQueryUsing(fn (Builder $query) => $query->whereIn('status', [OrderStatus::Cancelled, OrderStatus::Rejected])),
            'all' => Tab::make('Tất cả'),
        ];
    }
}
