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
        return [
            'open' => Tab::make('Live queue')->modifyQueryUsing(fn (Builder $query) => $query->whereIn('status', OrderStatus::openCases())),
            'awaiting' => Tab::make('Awaiting confirmation')->modifyQueryUsing(fn (Builder $query) => $query->where('status', OrderStatus::Pending)),
            'unpaid' => Tab::make('Awaiting payment')->modifyQueryUsing(fn (Builder $query) => $query->where('status', OrderStatus::AwaitingPayment)),
            'ready' => Tab::make('Ready')->modifyQueryUsing(fn (Builder $query) => $query->where('status', OrderStatus::Ready)),
            'all' => Tab::make('All'),
        ];
    }
}
