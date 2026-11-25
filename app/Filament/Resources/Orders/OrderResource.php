<?php

declare(strict_types=1);

namespace App\Filament\Resources\Orders;

use App\Enums\Order\OrderStatus;
use App\Enums\Order\OrderType;
use App\Filament\NavigationGroup;
use App\Filament\Resources\Orders\Pages\ListOrders;
use App\Filament\Resources\Orders\Pages\ViewOrder;
use App\Filament\Resources\Reservations\ReservationResource;
use App\Filament\Support\BranchPickerFilter;
use App\Filament\Support\ScopedToUserBranches;
use App\Filament\Support\SentenceCaseLabels;
use App\Models\Order;
use App\Models\OrderItem;
use App\Services\Stay\FolioService;
use App\Support\BranchScope;
use BackedEnum;
use Filament\Actions\ActionGroup;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class OrderResource extends Resource
{
    use ScopedToUserBranches;
    use SentenceCaseLabels;

    protected static ?string $model = Order::class;

    protected static ?string $modelLabel = 'đơn hàng';

    protected static ?string $pluralModelLabel = 'đơn hàng';

    protected static ?string $navigationLabel = 'Đơn hàng';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShoppingBag;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Operations;

    protected static ?int $navigationSort = 1;

    protected static ?string $recordTitleAttribute = 'code';

    public static function getNavigationBadge(): ?string
    {
        $user = auth()->user();

        if ($user === null || ! $user->can('viewAny', Order::class)) {
            return null;
        }

        $count = Order::query()->forUserScope($user)->where('status', OrderStatus::Pending)->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['branch:id,name', 'items.modifiers', 'reservation:id,code', 'payments']))
            ->poll('10s')
            ->defaultSort('created_at', 'desc')
            ->stackedOnMobile()
            ->searchPlaceholder('Mã đơn, tên khách')
            ->columns([
                TextColumn::make('code')->label('Mã đơn')->searchable()->weight('bold')->fontFamily('mono')
                    ->description(fn (Order $o) => $o->created_at->setTimezone(config('campe.display_timezone'))->format('H:i d/m').($o->reservation ? ' · '.$o->reservation->code : '')),
                TextColumn::make('customer_name')->label('Khách hàng')->searchable()->description(fn (Order $o) => $o->type->getLabel().($o->delivery_location ? ' · '.$o->delivery_location : '')),
                TextColumn::make('items_summary')->label('Món')->wrap()->state(fn (Order $o) => $o->items->map(fn (OrderItem $i) => "{$i->quantity}× {$i->product_name} ({$i->variant_name})")->join(', ')),
                TextColumn::make('branch.name')->label('Chi nhánh')->visible(fn () => ! BranchScope::isSingleBranch(auth()->user()))->toggleable(),
                TextColumn::make('status')->label('Trạng thái')->badge(),
                TextColumn::make('total')->label('Tổng tiền')->formatStateUsing(fn ($state) => format_money($state))->alignEnd()
                    ->description(fn (Order $o) => $o->isChargedToStay() ? 'Ghi vào lưu trú' : app(FolioService::class)->orderStatus($o)->getLabel()),
            ])
            ->filters([
                SelectFilter::make('status')->label('Trạng thái')->options(OrderStatus::class)->multiple(),
                SelectFilter::make('type')->label('Hình thức')->options(OrderType::class),
                BranchPickerFilter::make('branch_id')->label('Chi nhánh')->options(fn () => BranchScope::options(auth()->user()))
                    ->visible(fn () => ! BranchScope::isSingleBranch(auth()->user())),
            ])
            ->recordActions([
                OrderActions::advance(),
                ViewAction::make()->iconButton(),
                ActionGroup::make([OrderActions::recordPayment(), OrderActions::invoice(), OrderActions::reject(), OrderActions::cancel()]),
            ])
            ->emptyStateHeading('Chưa có đơn hàng')
            ->emptyStateDescription('Đơn trực tuyến mới tự động hiển thị.');
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->columns(3)->components([
            Section::make('Món')->columnSpan(2)->schema([
                RepeatableEntry::make('items')->hiddenLabel()->columns(4)->schema([
                    TextEntry::make('product_name')->hiddenLabel()->weight('medium')
                        ->formatStateUsing(fn ($state, OrderItem $record) => "{$record->quantity}× {$state}"),
                    TextEntry::make('variant_name')->hiddenLabel(),
                    TextEntry::make('modifiers.option_name')->hiddenLabel()->badge()->placeholder('—'),
                    TextEntry::make('line_total')->hiddenLabel()->alignEnd()->formatStateUsing(fn ($state) => format_money($state)),
                    TextEntry::make('note')->hiddenLabel()->placeholder('')->columnSpanFull()->color('warning')->icon('heroicon-o-pencil'),
                ]),
                TextEntry::make('total')->label('Tổng tiền')->formatStateUsing(fn ($state) => format_money($state))->weight('bold'),
                TextEntry::make('notes')->label('Ghi chú đơn')->placeholder('—'),
            ]),
            Section::make('Đơn hàng')->columnSpan(1)->schema([
                TextEntry::make('code')->label('Mã đơn')->copyable()->fontFamily('mono'),
                TextEntry::make('status')->label('Trạng thái')->badge(),
                TextEntry::make('type')->label('Hình thức')->badge()->color('gray'),
                TextEntry::make('reservation.code')->label('Lưu trú liên kết')->placeholder('—')
                    ->url(fn (Order $o) => $o->reservation ? ReservationResource::getUrl('view', ['record' => $o->reservation]) : null),
                TextEntry::make('delivery_location')->label('Bàn / lều')->placeholder('—'),
                TextEntry::make('customer_name')->label('Khách hàng'),
                TextEntry::make('customer_phone')->label('Số điện thoại'),
                TextEntry::make('payment_method')->label('Thanh toán'),
                TextEntry::make('created_at')->label('Thời gian đặt')->dateTime('H:i d/m/Y', config('campe.display_timezone')),
                TextEntry::make('cancellation_reason')->label('Lý do hủy')->visible(fn (Order $o) => $o->cancelled_at !== null),
            ]),
        ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListOrders::route('/'),
            'view' => ViewOrder::route('/{record}'),
        ];
    }
}
