<?php

declare(strict_types=1);

namespace App\Filament\Resources\Reservations;

use App\Enums\Reservation\ReservationStatus;
use App\Filament\NavigationGroup;
use App\Filament\Resources\Reservations\Pages\ListReservations;
use App\Filament\Resources\Reservations\Pages\ViewReservation;
use App\Filament\Support\ScopedToUserBranches;
use App\Models\Payment;
use App\Models\Reservation;
use App\Support\BranchScope;
use BackedEnum;
use Filament\Actions\ActionGroup;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class ReservationResource extends Resource
{
    use ScopedToUserBranches;

    protected static ?string $model = Reservation::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDays;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Operations;

    protected static ?int $navigationSort = 2;

    protected static ?string $recordTitleAttribute = 'code';

    public static function getNavigationBadge(): ?string
    {
        $user = auth()->user();

        if ($user === null || ! $user->can('viewAny', Reservation::class)) {
            return null;
        }

        $count = Reservation::query()->forUserScope($user)->where('status', ReservationStatus::Confirmed)
            ->where('check_in', now(config('campe.display_timezone'))->toDateString())->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Arrivals today';
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['branch:id,name', 'accommodationType:id,name']))
            ->defaultSort('check_in')
            ->columns([
                TextColumn::make('code')->searchable()->copyable()->weight('medium'),
                TextColumn::make('guest_name')->label('Guest')->searchable()->description(fn (Reservation $r) => $r->guest_phone),
                TextColumn::make('accommodationType.name')->label('Stay')->description(fn (Reservation $r) => "× {$r->quantity} · {$r->guests} guests"),
                TextColumn::make('check_in')->date('D d M')->sortable()->description(fn (Reservation $r) => '→ '.$r->check_out->format('D d M').' · '.$r->nights.' night(s)'),
                TextColumn::make('branch.name')->label('Branch')->visible(fn () => ! BranchScope::isSingleBranch(auth()->user()))->toggleable(),
                TextColumn::make('status')->badge(),
                TextColumn::make('payment_method')->label('Payment')->badge()->color('gray')->toggleable(),
                TextColumn::make('total')->formatStateUsing(fn ($state) => format_money($state))->alignEnd(),
                TextColumn::make('created_at')->label('Booked')->since()->sortable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')->options(ReservationStatus::class)->multiple(),
                SelectFilter::make('branch_id')->label('Branch')->options(fn () => BranchScope::options(auth()->user()))
                    ->visible(fn () => ! BranchScope::isSingleBranch(auth()->user())),
                Filter::make('stay_dates')
                    ->schema([DatePicker::make('from')->label('Staying from'), DatePicker::make('until')->label('Staying until')])
                    ->query(fn (Builder $query, array $data) => $query
                        ->when($data['from'] ?? null, fn (Builder $q, $d) => $q->where('check_out', '>', $d))
                        ->when($data['until'] ?? null, fn (Builder $q, $d) => $q->where('check_in', '<=', $d))),
            ])
            ->recordActions([
                ViewAction::make(),
                ActionGroup::make(ReservationActions::all()),
            ])
            ->emptyStateHeading('No reservations')
            ->emptyStateDescription('Bookings made on the website appear here.');
    }

    public static function infolist(Schema $schema): Schema
    {
        $canSeeContact = fn (Reservation $record) => auth()->user()->can('viewContactDetails', $record);

        return $schema->columns(3)->components([
            Section::make('Stay')->columnSpan(2)->columns(3)->schema([
                TextEntry::make('code')->copyable(),
                TextEntry::make('status')->badge(),
                TextEntry::make('branch.name')->label('Branch'),
                TextEntry::make('accommodationType.name')->label('Accommodation'),
                TextEntry::make('quantity')->label('Units'),
                TextEntry::make('guests'),
                TextEntry::make('check_in')->date('l d M Y'),
                TextEntry::make('check_out')->date('l d M Y'),
                TextEntry::make('nights'),
                TextEntry::make('units.name')->label('Assigned units')->badge()->placeholder('Not assigned yet')->columnSpanFull(),
                TextEntry::make('special_requests')->placeholder('—')->columnSpanFull(),
            ]),
            Section::make('Guest')->columnSpan(1)->schema([
                TextEntry::make('guest_name')->label('Name'),
                TextEntry::make('guest_phone')->label('Phone'),
                TextEntry::make('guest_email')->label('Email')->visible($canSeeContact),
            ]),
            Section::make('Price breakdown')->columnSpan(2)->schema([
                RepeatableEntry::make('nightsBreakdown')->hiddenLabel()->columns(3)->schema([
                    TextEntry::make('date')->date('D d M Y')->hiddenLabel(),
                    TextEntry::make('quantity')->hiddenLabel()->formatStateUsing(fn ($state) => "× {$state}"),
                    TextEntry::make('unit_price')->hiddenLabel()->formatStateUsing(fn ($state) => format_money($state).' / unit'),
                ]),
                TextEntry::make('total')->formatStateUsing(fn ($state) => format_money($state))->weight('bold'),
            ]),
            Section::make('Payments')->columnSpan(1)->visible(fn () => auth()->user()->can('viewAny', Payment::class))->schema([
                RepeatableEntry::make('payments')->hiddenLabel()->schema([
                    TextEntry::make('reference')->hiddenLabel()->weight('medium'),
                    TextEntry::make('status')->hiddenLabel()->badge(),
                    TextEntry::make('amount')->hiddenLabel()->formatStateUsing(fn ($state, $record) => format_money($state).' · '.$record->method->getLabel()),
                ])->placeholder('No payments'),
            ]),
            Section::make('Timeline')->columnSpan(1)->schema([
                TextEntry::make('created_at')->label('Booked')->dateTime('d M Y H:i', config('campe.display_timezone')),
                TextEntry::make('hold_expires_at')->label('Hold expires')->dateTime('d M Y H:i', config('campe.display_timezone'))->placeholder('—'),
                TextEntry::make('confirmed_at')->dateTime('d M Y H:i', config('campe.display_timezone'))->placeholder('—'),
                TextEntry::make('checked_in_at')->dateTime('d M Y H:i', config('campe.display_timezone'))->placeholder('—'),
                TextEntry::make('checked_out_at')->dateTime('d M Y H:i', config('campe.display_timezone'))->placeholder('—'),
                TextEntry::make('cancellation_reason')->visible(fn (Reservation $r) => $r->cancelled_at !== null),
            ]),
        ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListReservations::route('/'),
            'view' => ViewReservation::route('/{record}'),
        ];
    }
}
