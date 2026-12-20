<?php

declare(strict_types=1);

namespace App\Filament\Resources\Promotions\RelationManagers;

use App\Enums\Promotion\PromotionChannel;
use App\Enums\Promotion\RedemptionStatus;
use App\Models\Order;
use App\Models\PromotionRedemption;
use App\Models\Reservation;
use App\Support\Money;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Read-only usage report of one promotion, limited to the viewer's branches. */
class RedemptionsRelationManager extends RelationManager
{
    protected static string $relationship = 'redemptions';

    protected static ?string $title = 'Báo cáo lượt dùng';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return (bool) auth()->user()?->can('view', $ownerRecord);
    }

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        $user = auth()->user();

        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->forUserScope($user)->with(['redeemable', 'branch:id,name', 'user:id,name']))
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('created_at')->label('Thời điểm')->dateTime('d/m/Y H:i', config('campe.display_timezone')),
                TextColumn::make('redeemable_code')->label('Đơn / đặt chỗ')->fontFamily('mono')
                    ->state(fn (PromotionRedemption $record) => $record->redeemable instanceof Reservation || $record->redeemable instanceof Order ? $record->redeemable->code : '—'),
                TextColumn::make('channel')->label('Loại đơn')->badge(),
                TextColumn::make('branch.name')->label('Chi nhánh'),
                TextColumn::make('customer')->label('Khách')
                    ->state(fn (PromotionRedemption $record) => $record->user?->name ?? ($record->customer_key ? 'Khách tại quầy' : 'Khách vãng lai')),
                TextColumn::make('subtotal')->label('Giá trị đơn')->alignEnd()->formatStateUsing(fn ($state) => Money::of((string) $state)->format()),
                TextColumn::make('amount')->label('Tiền giảm')->alignEnd()->formatStateUsing(fn ($state) => Money::of((string) $state)->format()),
                TextColumn::make('status')->label('Trạng thái')->badge(),
            ])
            ->filters([
                SelectFilter::make('status')->label('Trạng thái')->options(RedemptionStatus::class),
                SelectFilter::make('channel')->label('Loại đơn')->options(PromotionChannel::class),
            ])
            ->emptyStateHeading('Chưa có lượt dùng');
    }
}
