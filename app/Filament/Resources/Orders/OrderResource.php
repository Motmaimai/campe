<?php

declare(strict_types=1);

namespace App\Filament\Resources\Orders;

use App\Enums\Order\OrderStatus;
use App\Enums\Order\OrderType;
use App\Filament\NavigationGroup;
use App\Filament\Resources\Orders\Pages\ListOrders;
use App\Filament\Resources\Orders\Pages\ViewOrder;
use App\Filament\Support\ScopedToUserBranches;
use App\Models\Order;
use App\Models\OrderItem;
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

    protected static ?string $model = Order::class;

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
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['branch:id,name', 'items.modifiers']))
            ->poll('10s')
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('code')->searchable()->weight('bold')->description(fn (Order $o) => $o->created_at->setTimezone(config('campe.display_timezone'))->format('H:i')),
                TextColumn::make('customer_name')->label('Customer')->searchable()->description(fn (Order $o) => $o->type->getLabel().($o->delivery_location ? ' · '.$o->delivery_location : '')),
                TextColumn::make('items_summary')->label('Items')->wrap()->state(fn (Order $o) => $o->items->map(fn (OrderItem $i) => "{$i->quantity}× {$i->product_name} ({$i->variant_name})")->join(', ')),
                TextColumn::make('branch.name')->label('Branch')->visible(fn () => ! BranchScope::isSingleBranch(auth()->user()))->toggleable(),
                TextColumn::make('status')->badge(),
                TextColumn::make('total')->formatStateUsing(fn ($state) => format_money($state))->alignEnd(),
            ])
            ->filters([
                SelectFilter::make('status')->options(OrderStatus::class)->multiple(),
                SelectFilter::make('type')->options(OrderType::class),
                SelectFilter::make('branch_id')->label('Branch')->options(fn () => BranchScope::options(auth()->user()))
                    ->visible(fn () => ! BranchScope::isSingleBranch(auth()->user())),
            ])
            ->recordActions([
                OrderActions::advance(),
                ViewAction::make()->iconButton(),
                ActionGroup::make([OrderActions::recordPayment(), OrderActions::reject(), OrderActions::cancel()]),
            ])
            ->emptyStateHeading('No orders here')
            ->emptyStateDescription('New online orders appear automatically.');
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->columns(3)->components([
            Section::make('Items')->columnSpan(2)->schema([
                RepeatableEntry::make('items')->hiddenLabel()->columns(4)->schema([
                    TextEntry::make('product_name')->hiddenLabel()->weight('medium')
                        ->formatStateUsing(fn ($state, OrderItem $record) => "{$record->quantity}× {$state}"),
                    TextEntry::make('variant_name')->hiddenLabel(),
                    TextEntry::make('modifiers.option_name')->hiddenLabel()->badge()->placeholder('—'),
                    TextEntry::make('line_total')->hiddenLabel()->alignEnd()->formatStateUsing(fn ($state) => format_money($state)),
                    TextEntry::make('note')->hiddenLabel()->placeholder('')->columnSpanFull()->color('warning')->icon('heroicon-o-pencil'),
                ]),
                TextEntry::make('total')->formatStateUsing(fn ($state) => format_money($state))->weight('bold'),
                TextEntry::make('notes')->label('Order notes')->placeholder('—'),
            ]),
            Section::make('Order')->columnSpan(1)->schema([
                TextEntry::make('code')->copyable(),
                TextEntry::make('status')->badge(),
                TextEntry::make('type')->badge()->color('gray'),
                TextEntry::make('delivery_location')->label('Table / tent')->placeholder('—'),
                TextEntry::make('customer_name')->label('Customer'),
                TextEntry::make('customer_phone')->label('Phone'),
                TextEntry::make('payment_method')->label('Payment'),
                TextEntry::make('created_at')->label('Placed')->dateTime('d M Y H:i', config('campe.display_timezone')),
                TextEntry::make('cancellation_reason')->visible(fn (Order $o) => $o->cancelled_at !== null),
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
