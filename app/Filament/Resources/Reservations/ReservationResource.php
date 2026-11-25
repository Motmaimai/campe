<?php

declare(strict_types=1);

namespace App\Filament\Resources\Reservations;

use App\Enums\Reservation\ReservationStatus;
use App\Filament\NavigationGroup;
use App\Filament\Resources\Reservations\Pages\ListReservations;
use App\Filament\Resources\Reservations\Pages\ViewReservation;
use App\Filament\Support\BranchPickerFilter;
use App\Filament\Support\ScopedToUserBranches;
use App\Filament\Support\SentenceCaseLabels;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\RoomHandover;
use App\Models\RoomInspectionIncident;
use App\Services\Handover\HandoverService;
use App\Services\Stay\FolioService;
use App\Support\BranchScope;
use BackedEnum;
use Filament\Actions\ActionGroup;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Components\ViewEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use UnitEnum;

/** Front-desk reservations: one screen per booking with folio, orders, payments and every action. */
class ReservationResource extends Resource
{
    use ScopedToUserBranches;
    use SentenceCaseLabels;

    protected static ?string $model = Reservation::class;

    protected static ?string $modelLabel = 'đặt chỗ';

    protected static ?string $pluralModelLabel = 'đặt chỗ';

    protected static ?string $navigationLabel = 'Đặt chỗ';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDays;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Operations;

    protected static ?int $navigationSort = 2;

    protected static ?string $recordTitleAttribute = 'code';

    /** @return list<string> */
    public static function getGloballySearchableAttributes(): array
    {
        return ['code', 'guest_name', 'guest_phone'];
    }

    public static function getNavigationBadge(): ?string
    {
        $user = auth()->user();

        if ($user === null || ! $user->can('viewAny', Reservation::class)) {
            return null;
        }

        // Requests that need someone at the desk now.
        $count = Reservation::query()->forUserScope($user)->where(fn (Builder $q) => $q
            ->where(fn (Builder $w) => $w->where('status', ReservationStatus::Confirmed)->whereNotNull('checkin_requested_at'))
            ->orWhere(fn (Builder $w) => $w->where('status', ReservationStatus::CheckedIn)->whereNotNull('checkout_requested_at')))->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Yêu cầu nhận/trả phòng đang chờ';
    }

    public static function table(Table $table): Table
    {
        $folios = app(FolioService::class);

        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['branch', 'accommodationType:id,name', 'units:id,name', 'payments.refunds', 'orders.items', 'charges']))
            ->defaultSort('check_in')
            ->stackedOnMobile()
            ->searchPlaceholder('Mã đặt chỗ, tên, số điện thoại')
            ->columns([
                TextColumn::make('code')->label('Mã')->searchable()->copyable()->copyMessage('Đã sao chép')->weight('bold')->fontFamily('mono')
                    ->description(fn (Reservation $r) => $r->stayPhase()->getLabel()),
                TextColumn::make('guest_name')->label('Khách hàng')->searchable(['guest_name', 'guest_phone'])->description(fn (Reservation $r) => $r->guest_phone),
                TextColumn::make('accommodationType.name')->label('Chỗ ở')
                    ->description(fn (Reservation $r) => ($r->units->isNotEmpty() ? $r->units->pluck('name')->join(', ').' · ' : '')."× {$r->quantity} · {$r->guests} khách"),
                TextColumn::make('check_in')->label('Nhận → trả phòng')->sortable()
                    ->formatStateUsing(fn (Reservation $r) => $r->check_in->format('d/m').' → '.$r->check_out->format('d/m/Y'))
                    ->description(fn (Reservation $r) => $r->nights.' đêm'),
                TextColumn::make('branch.name')->label('Chi nhánh')->visible(fn () => ! BranchScope::isSingleBranch(auth()->user()))->toggleable(),
                TextColumn::make('status')->label('Trạng thái')->badge()
                    ->description(fn (Reservation $r) => match (true) {
                        $r->checkout_requested_at !== null && $r->status === ReservationStatus::CheckedIn => '🧳 Khách yêu cầu trả phòng',
                        $r->checkin_requested_at !== null && $r->status === ReservationStatus::Confirmed => '🛎️ Khách đã làm thủ tục online',
                        default => null,
                    }),
                TextColumn::make('total')->label('Tổng / còn thiếu')->alignEnd()
                    ->state(fn (Reservation $r) => $folios->for($r)->total->format())
                    ->description(fn (Reservation $r) => ($f = $folios->for($r))->isSettled() ? 'Đã thanh toán đủ' : 'Còn '.$f->balance->format())
                    ->color(fn (Reservation $r) => $folios->for($r)->isSettled() ? 'success' : 'warning'),
                TextColumn::make('payment_method')->label('Phương thức')->badge()->color('gray')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('created_at')->label('Đặt lúc')->since()->sortable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')->label('Trạng thái')->options(ReservationStatus::class)->multiple(),
                BranchPickerFilter::make('branch_id')->label('Chi nhánh')->options(fn () => BranchScope::options(auth()->user()))
                    ->visible(fn () => ! BranchScope::isSingleBranch(auth()->user())),
                Filter::make('stay_dates')
                    ->schema([DatePicker::make('from')->label('Lưu trú từ ngày'), DatePicker::make('until')->label('Lưu trú đến ngày')])
                    ->query(fn (Builder $query, array $data) => $query
                        ->when($data['from'] ?? null, fn (Builder $q, $d) => $q->where('check_out', '>', $d))
                        ->when($data['until'] ?? null, fn (Builder $q, $d) => $q->where('check_in', '<=', $d))),
            ])
            ->recordUrl(fn (Reservation $record) => static::getUrl('view', ['record' => $record]))
            ->recordActions([
                ReservationActions::checkIn(),
                ReservationActions::checkOut(),
                ActionGroup::make([ViewAction::make()->label('Xem chi tiết'), ...ReservationActions::secondary()])->tooltip('Thao tác khác'),
            ])
            ->poll('30s')
            ->emptyStateHeading('Chưa có đặt chỗ')
            ->emptyStateDescription('Đặt chỗ từ website sẽ hiển thị tại đây.');
    }

    public static function infolist(Schema $schema): Schema
    {
        $canSeeContact = fn (Reservation $record) => auth()->user()->can('viewContactDetails', $record);
        $folio = fn (Reservation $record) => app(FolioService::class)->for($record);
        $tz = config('campe.display_timezone');

        return $schema->columns(3)->components([
            Section::make('Lưu trú')->columnSpan(['default' => 3, 'lg' => 2])->columns(['default' => 2, 'md' => 3])->schema([
                TextEntry::make('code')->label('Mã đặt chỗ')->copyable()->weight('bold')->fontFamily('mono'),
                TextEntry::make('phase')->label('Tình trạng')->state(fn (Reservation $r) => $r->stayPhase())->badge(),
                TextEntry::make('branch.name')->label('Chi nhánh'),
                TextEntry::make('accommodationType.name')->label('Chỗ ở')->state(fn (Reservation $r) => $r->accommodationType->name.' × '.$r->quantity),
                TextEntry::make('units.name')->label('Chỗ đã gán')->badge()->placeholder('Chưa gán'),
                TextEntry::make('guests')->label('Số khách'),
                TextEntry::make('check_in')->label('Nhận phòng')->state(fn (Reservation $r) => vn_date($r->check_in).' · '.substr((string) $r->branch->check_in_time, 0, 5)),
                TextEntry::make('check_out')->label('Trả phòng')->state(fn (Reservation $r) => vn_date($r->check_out).' · '.substr((string) $r->branch->check_out_time, 0, 5)),
                TextEntry::make('nights')->label('Số đêm'),
                TextEntry::make('special_requests')->label('Yêu cầu đặc biệt')->placeholder('—')->columnSpanFull(),
            ]),
            Section::make('Khách hàng')->columnSpan(['default' => 3, 'lg' => 1])->schema([
                TextEntry::make('guest_name')->label('Họ tên'),
                TextEntry::make('guest_phone')->label('Số điện thoại')->url(fn (Reservation $r) => 'tel:'.preg_replace('/[^0-9+]/', '', $r->guest_phone)),
                TextEntry::make('guest_email')->label('Email')->visible($canSeeContact),
                TextEntry::make('checkin_online')->label('Thủ tục nhận phòng online')
                    ->state(fn (Reservation $r) => $r->checkin_requested_at
                        ? $r->checkin_requested_at->setTimezone($tz)->format('H:i d/m').' · '.(($r->checkin_details['guest_name'] ?? '').' · '.($r->checkin_details['guests'] ?? $r->guests).' khách'.(! empty($r->checkin_details['arrival_time']) ? ' · đến '.$r->checkin_details['arrival_time'] : ''))
                        : null)
                    ->placeholder('Chưa làm'),
                TextEntry::make('checkin_note')->label('Ghi chú khi nhận phòng')->state(fn (Reservation $r) => $r->checkin_details['note'] ?? null)->placeholder('—'),
            ]),
            Section::make('Hồ sơ thanh toán')->columnSpan(['default' => 3, 'lg' => 2])->columns(['default' => 2, 'md' => 3])->schema([
                TextEntry::make('room_total')->label('Tiền phòng')->state(fn (Reservation $r) => $folio($r)->roomTotal->format()),
                TextEntry::make('orders_total')->label('Đồ uống ghi vào lưu trú')->state(fn (Reservation $r) => $folio($r)->ordersTotal->format()),
                TextEntry::make('charges_total')->label('Phụ phí − giảm giá')->state(fn (Reservation $r) => $folio($r)->chargesTotal->format().' − '.$folio($r)->discountsTotal->format()),
                TextEntry::make('folio_total')->label('Tổng cộng')->state(fn (Reservation $r) => $folio($r)->total->format())->weight('bold'),
                TextEntry::make('folio_paid')->label('Đã thanh toán')->state(fn (Reservation $r) => $folio($r)->paid->format())->color('success'),
                TextEntry::make('folio_balance')->label('Còn phải thu')->state(fn (Reservation $r) => $folio($r)->balance->format())->weight('bold')
                    ->color(fn (Reservation $r) => $folio($r)->isSettled() ? 'success' : 'warning'),
                RepeatableEntry::make('charges')->label('Phụ phí / dịch vụ / giảm giá')->columnSpanFull()->columns(['default' => 2, 'md' => 4])
                    ->state(fn (Reservation $r) => $r->charges()->whereNull('voided_at')->get())
                    ->schema([
                        TextEntry::make('description')->hiddenLabel(),
                        TextEntry::make('kind')->hiddenLabel()->badge(),
                        TextEntry::make('quantity')->hiddenLabel()->formatStateUsing(fn ($state) => "× {$state}"),
                        TextEntry::make('amount')->hiddenLabel()->formatStateUsing(fn ($state) => format_money($state)),
                    ])->placeholder('Chưa có'),
            ]),
            Section::make('Dòng thời gian')->columnSpan(['default' => 3, 'lg' => 1])->schema([
                TextEntry::make('created_at')->label('Đặt chỗ')->dateTime('H:i d/m/Y', $tz),
                TextEntry::make('hold_expires_at')->label('Hết hạn giữ chỗ')->dateTime('H:i d/m/Y', $tz)->placeholder('—'),
                TextEntry::make('confirmed_at')->label('Xác nhận')->dateTime('H:i d/m/Y', $tz)->placeholder('—'),
                TextEntry::make('checked_in_at')->label('Nhận phòng')->dateTime('H:i d/m/Y', $tz)->placeholder('—'),
                TextEntry::make('checkout_requested_at')->label('Yêu cầu trả phòng')->dateTime('H:i d/m/Y', $tz)->placeholder('—'),
                TextEntry::make('checked_out_at')->label('Trả phòng')->dateTime('H:i d/m/Y', $tz)->placeholder('—'),
                TextEntry::make('cancellation_reason')->label('Lý do hủy')->visible(fn (Reservation $r) => $r->cancelled_at !== null),
            ]),
            Section::make('Đơn đồ uống')->columnSpan(['default' => 3, 'lg' => 2])->schema([
                RepeatableEntry::make('orders')->label('Đơn đồ uống')->hiddenLabel()->columns(['default' => 2, 'md' => 4])->schema([
                    TextEntry::make('code')->hiddenLabel()->weight('medium')->fontFamily('mono'),
                    TextEntry::make('status')->hiddenLabel()->badge(),
                    TextEntry::make('payment_method')->hiddenLabel()->badge()->color('gray'),
                    TextEntry::make('total')->hiddenLabel()->formatStateUsing(fn ($state) => format_money($state)),
                ])->placeholder('Chưa có đơn'),
            ]),
            Section::make('Biên bản bàn giao & kiểm kê')->columnSpanFull()
                ->description('Biên bản nhận/trả phòng đã lập tại Cổng vận hành: danh sách tài sản, chữ ký và bất thường.')
                ->schema([
                    ViewEntry::make('handover_summary')->hiddenLabel()
                        ->view('filament.reservations.handovers')
                        ->state(fn (Reservation $r): array => self::handoverSummary($r)),
                ]),
            Section::make('Giao dịch')->columnSpan(['default' => 3, 'lg' => 1])->visible(fn () => auth()->user()->can('viewAny', Payment::class))->schema([
                RepeatableEntry::make('payments')->label('Giao dịch')->hiddenLabel()->schema([
                    TextEntry::make('reference')->hiddenLabel()->weight('medium')->fontFamily('mono'),
                    TextEntry::make('status')->hiddenLabel()->badge(),
                    TextEntry::make('amount')->hiddenLabel()->formatStateUsing(fn ($state, $record) => format_money($state).' · '.$record->method->getLabel().' · '.$record->purpose->getLabel()),
                    TextEntry::make('desk_evidence')->hiddenLabel()
                        ->state(fn (Payment $record) => $record->proof_path ? 'Xem ảnh giao dịch'.($record->recordedBy ? ' · thu bởi '.$record->recordedBy->name : '') : ($record->recordedBy ? 'Thu bởi '.$record->recordedBy->name : null))
                        ->url(fn (Payment $record) => $record->proof_path ? route('staff.payments.proof', $record->reference) : null, shouldOpenInNewTab: true)
                        ->color('primary')->size('sm'),
                ])->placeholder('Chưa có giao dịch'),
            ]),
        ]);
    }

    /**
     * Handovers and incidents of a stay, loaded once for the admin view (no queries in Blade).
     *
     * @return array{handovers: Collection<int, RoomHandover>, incidents: Collection<int, RoomInspectionIncident>, verified: array<int, bool>, tz: string, canOpen: bool}
     */
    public static function handoverSummary(Reservation $reservation): array
    {
        $handovers = $reservation->handovers()->with(['items', 'signatures', 'createdBy:id,name'])->orderBy('id')->get();
        $service = app(HandoverService::class);

        return [
            'handovers' => $handovers,
            'incidents' => $reservation->incidents()->with('reportedBy:id,name')->get(),
            'verified' => $handovers->filter(fn (RoomHandover $h) => $h->document_hash !== null)
                ->mapWithKeys(fn (RoomHandover $h) => [$h->id => $service->verify($h)])->all(),
            'tz' => $reservation->branch->timezone,
            'canOpen' => (bool) auth()->user()?->role->canAccessStaff(),
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListReservations::route('/'),
            'view' => ViewReservation::route('/{record}'),
        ];
    }
}
