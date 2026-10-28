<?php

declare(strict_types=1);

namespace App\Filament\Resources\Payments;

use App\Enums\Payment\PaymentMethod;
use App\Enums\Payment\PaymentStatus;
use App\Filament\NavigationGroup;
use App\Filament\Resources\Payments\Pages\ListPayments;
use App\Filament\Support\DomainAction;
use App\Filament\Support\ScopedToUserBranches;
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
                TextColumn::make('payable')->label('For')->state(fn (Payment $p) => match (true) {
                    $p->payable instanceof Reservation => 'Stay '.$p->payable->code,
                    $p->payable instanceof Order => 'Order '.$p->payable->code,
                    default => '—',
                }),
                TextColumn::make('branch.name')->label('Branch')->visible(fn () => ! BranchScope::isSingleBranch(auth()->user()))->toggleable(),
                TextColumn::make('method')->badge()->color('gray'),
                TextColumn::make('status')->badge(),
                TextColumn::make('amount')->formatStateUsing(fn ($state) => format_money($state))->alignEnd(),
                TextColumn::make('refunded')->label('Refunded')->state(fn (Payment $p) => $p->refundedMoney()->isZero() ? '—' : $p->refundedMoney()->format())->alignEnd()->toggleable(),
                TextColumn::make('succeeded_at')->label('Paid at')->dateTime('d M H:i', config('campe.display_timezone'))->placeholder('—')->sortable(),
                TextColumn::make('recorder.name')->label('Recorded by')->placeholder('Provider')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('provider_reference')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')->options(PaymentStatus::class)->multiple(),
                SelectFilter::make('method')->options(PaymentMethod::class),
                SelectFilter::make('branch_id')->label('Branch')->options(fn () => BranchScope::options(auth()->user()))
                    ->visible(fn () => ! BranchScope::isSingleBranch(auth()->user())),
            ])
            ->recordActions([ActionGroup::make([
                Action::make('record_received')
                    ->label('Record as received')->icon('heroicon-o-check-circle')->color('success')
                    ->visible(fn (Payment $record) => $record->status === PaymentStatus::Pending
                        && in_array($record->method, [PaymentMethod::PayAtBranch, PaymentMethod::BankTransfer], true)
                        && auth()->user()->can('recordOffline', $record))
                    ->requiresConfirmation()
                    ->modalDescription(fn (Payment $record) => 'Confirm '.format_money($record->amount).' was received for reference '.$record->reference.'. This confirms the booking/order.')
                    ->action(fn (Payment $record) => DomainAction::run(
                        fn () => app(PaymentService::class)->recordOfflinePayment(auth()->user(), $record),
                        'Payment recorded',
                    )),
                Action::make('refund')
                    ->label('Refund')->icon('heroicon-o-arrow-uturn-left')->color('danger')
                    ->visible(fn (Payment $record) => in_array($record->status, [PaymentStatus::Succeeded, PaymentStatus::PartiallyRefunded], true)
                        && auth()->user()->can('refund', $record))
                    ->schema(fn (Payment $record) => [
                        TextInput::make('amount')->numeric()->required()->minValue(1)
                            ->default(fn () => $record->netCapturedMoney()->toDecimal())
                            ->helperText('Refundable: '.$record->netCapturedMoney()->format())->suffix('₫'),
                        Textarea::make('reason')->required()->maxLength(255),
                    ])
                    ->modalDescription('For cash and bank transfers, return the money first, then record it here.')
                    ->action(fn (Payment $record, array $data) => DomainAction::run(
                        fn () => app(RefundService::class)->refund(auth()->user(), $record, (string) $data['amount'], $data['reason']),
                        'Refund recorded',
                    )),
            ])])
            ->emptyStateHeading('No payments');
    }

    public static function getPages(): array
    {
        return ['index' => ListPayments::route('/')];
    }
}
