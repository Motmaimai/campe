<?php

declare(strict_types=1);

namespace App\Filament\Resources\Payments\Pages;

use App\Enums\Payment\PaymentMethod;
use App\Enums\Payment\PaymentStatus;
use App\Filament\Resources\Payments\PaymentResource;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListPayments extends ListRecords
{
    protected static string $resource = PaymentResource::class;

    public function getTabs(): array
    {
        return [
            'all' => Tab::make('Tất cả'),
            'transfers' => Tab::make('Chuyển khoản cần đối soát')->modifyQueryUsing(fn (Builder $query) => $query
                ->where('status', PaymentStatus::Pending)->whereIn('method', PaymentMethod::transferMethods())),
            'captured' => Tab::make('Đã thu')->modifyQueryUsing(fn (Builder $query) => $query->whereIn('status', PaymentStatus::capturedCases())),
        ];
    }
}
