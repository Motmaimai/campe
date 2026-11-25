<?php

declare(strict_types=1);

namespace App\Filament\Resources\Payments;

use App\Enums\Payment\PaymentMethod;
use App\Enums\Payment\PaymentStatus;
use App\Filament\NavigationGroup;
use App\Filament\Resources\Payments\Pages\ListPayments;
use App\Filament\Support\BranchPickerFilter;
use App\Filament\Support\DomainAction;
use App\Filament\Support\ScopedToUserBranches;
use App\Filament\Support\SentenceCaseLabels;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Reservation;
use App\Services\Payment\PaymentService;
use App\Services\Payment\RefundService;
use App\Support\BranchScope;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class PaymentResource extends Resource
{
    use ScopedToUserBranches;
    use SentenceCaseLabels;

    protected static ?string $modelLabel = 'giao dịch';

    protected static ?string $pluralModelLabel = 'thanh toán';

    protected static ?string $navigationLabel = 'Thanh toán';

    protected static ?string $model = Payment::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Finance;

    protected static ?int $navigationSort = 1;

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['branch:id,name', 'payable', 'refunds', 'recorder:id,name']))
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('reference')->searchable()->copyable()->weight('medium'),
                TextColumn::make('payable')->label('Cho')->state(fn (Payment $p) => match (true) {
                    $p->payable instanceof Reservation => 'Lưu trú '.$p->payable->code,
                    $p->payable instanceof Order => 'Đơn '.$p->payable->code,
                    default => '—',
                }),
                TextColumn::make('branch.name')->label('Chi nhánh')->visible(fn () => ! BranchScope::isSingleBranch(auth()->user()))->toggleable(),
                TextColumn::make('method')->badge()->color('gray'),
                TextColumn::make('status')->badge(),
                TextColumn::make('amount')->formatStateUsing(fn ($state) => format_money($state))->alignEnd(),
                TextColumn::make('refunded')->label('Đã hoàn tiền')->state(fn (Payment $p) => $p->refundedMoney()->isZero() ? '—' : $p->refundedMoney()->format())->alignEnd()->toggleable(),
                TextColumn::make('succeeded_at')->label('Thanh toán lúc')->dateTime('d M H:i', config('campe.display_timezone'))->placeholder('—')->sortable(),
                TextColumn::make('recorder.name')->label('Người ghi nhận')->placeholder('Nhà cung cấp')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('provider_reference')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')->options(PaymentStatus::class)->multiple(),
                SelectFilter::make('method')->options(PaymentMethod::class),
                BranchPickerFilter::make('branch_id')->label('Chi nhánh')->options(fn () => BranchScope::options(auth()->user()))
                    ->visible(fn () => ! BranchScope::isSingleBranch(auth()->user())),
            ])
            ->recordActions([ActionGroup::make([
                Action::make('record_received')
                    ->label('Ghi nhận đã thu')->icon('heroicon-o-check-circle')->color('success')
                    ->visible(fn (Payment $record) => $record->status === PaymentStatus::Pending
                        && $record->method->canBeRecordedByStaff()
                        && auth()->user()->can('recordOffline', $record))
                    ->requiresConfirmation()
                    ->modalDescription(fn (Payment $record) => 'Xác nhận đã nhận '.format_money($record->amount).' cho mã '.$record->reference.'. Đặt chỗ/đơn hàng sẽ được xác nhận.')
                    ->action(fn (Payment $record) => DomainAction::run(
                        fn () => app(PaymentService::class)->recordOfflinePayment(auth()->user(), $record),
                        'Đã ghi nhận thanh toán',
                    )),
                Action::make('refund')
                    ->label('Hoàn tiền')->icon('heroicon-o-arrow-uturn-left')->color('danger')
                    ->visible(fn (Payment $record) => in_array($record->status, [PaymentStatus::Succeeded, PaymentStatus::PartiallyRefunded], true)
                        && auth()->user()->can('refund', $record))
                    ->schema(fn (Payment $record) => [
                        TextInput::make('amount')->numeric()->required()->minValue(1)
                            ->default(fn () => $record->netCapturedMoney()->toDecimal())
                            ->helperText('Có thể hoàn: '.$record->netCapturedMoney()->format())->suffix('₫'),
                        Textarea::make('reason')->required()->maxLength(255),
                    ])
                    ->modalDescription('Với tiền mặt và chuyển khoản, hãy hoàn tiền cho khách trước rồi ghi nhận tại đây.')
                    ->action(fn (Payment $record, array $data) => DomainAction::run(
                        fn () => app(RefundService::class)->refund(auth()->user(), $record, (string) $data['amount'], $data['reason']),
                        'Đã ghi nhận hoàn tiền',
                    )),
            ])])
            ->emptyStateHeading('Chưa có thanh toán');
    }

    public static function getPages(): array
    {
        return ['index' => ListPayments::route('/')];
    }
}
