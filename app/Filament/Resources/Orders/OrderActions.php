<?php

declare(strict_types=1);

namespace App\Filament\Resources\Orders;

use App\Enums\Order\OrderStatus;
use App\Enums\Payment\PaymentMethod;
use App\Enums\Payment\PaymentStatus;
use App\Filament\Support\DomainAction;
use App\Models\Order;
use App\Services\Order\OrderService;
use App\Services\Payment\PaymentService;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;

/** Order fulfilment actions; every transition goes through OrderService. */
final class OrderActions
{
    /** @return list<Action> */
    public static function all(): array
    {
        return [self::advance(), self::recordPayment(), self::reject(), self::cancel()];
    }

    public static function advance(): Action
    {
        return Action::make('advance')
            ->label(fn (Order $record) => match ($record->status->nextFulfilmentStep()) {
                OrderStatus::Confirmed => 'Confirm',
                OrderStatus::Preparing => 'Start preparing',
                OrderStatus::Ready => 'Mark ready',
                OrderStatus::Completed => 'Complete',
                default => 'Advance',
            })
            ->icon('heroicon-o-arrow-right-circle')
            ->color('primary')
            ->button()
            ->visible(fn (Order $record) => $record->status->nextFulfilmentStep() !== null && auth()->user()->can('process', $record))
            ->action(fn (Order $record) => DomainAction::run(
                fn () => app(OrderService::class)->transition(auth()->user(), $record, $record->status->nextFulfilmentStep()),
                "Order {$record->code} updated",
            ));
    }

    public static function reject(): Action
    {
        return Action::make('reject')
            ->label('Reject')->icon('heroicon-o-no-symbol')->color('danger')
            ->visible(fn (Order $record) => $record->status === OrderStatus::Pending && auth()->user()->can('process', $record))
            ->schema([Textarea::make('reason')->required()->maxLength(255)->placeholder('e.g. Out of oat milk')])
            ->action(fn (Order $record, array $data) => DomainAction::run(
                fn () => app(OrderService::class)->transition(auth()->user(), $record, OrderStatus::Rejected, $data['reason']),
                'Order rejected',
            ));
    }

    public static function cancel(): Action
    {
        return Action::make('cancel')
            ->label('Cancel')->icon('heroicon-o-x-circle')->color('danger')
            ->visible(fn (Order $record) => $record->status->canTransitionTo(OrderStatus::Cancelled)
                && $record->status !== OrderStatus::Pending
                && auth()->user()->can('process', $record))
            ->schema([Textarea::make('reason')->required()->maxLength(255)])
            ->action(fn (Order $record, array $data) => DomainAction::run(
                fn () => app(OrderService::class)->transition(auth()->user(), $record, OrderStatus::Cancelled, $data['reason']),
                'Order cancelled',
            ));
    }

    public static function recordPayment(): Action
    {
        $pending = fn (Order $record) => $record->payments()->where('status', PaymentStatus::Pending)
            ->whereIn('method', [PaymentMethod::PayAtBranch, PaymentMethod::VietQr])->first();

        return Action::make('record_payment')
            ->label(fn (Order $record) => $pending($record)?->method === PaymentMethod::VietQr ? 'VietQR transfer received' : 'Paid at counter')->icon('heroicon-o-banknotes')->color('success')
            ->visible(fn (Order $record) => ($p = $pending($record)) !== null && auth()->user()->can('recordOffline', $p))
            ->requiresConfirmation()
            ->modalDescription(fn (Order $record) => $pending($record)?->method === PaymentMethod::VietQr
                ? 'Confirm the VietQR transfer of '.format_money($record->total).' with content '.$pending($record)?->reference.' is on the bank statement.'
                : 'Confirm '.format_money($record->total).' was received at the counter.')
            ->action(fn (Order $record) => DomainAction::run(
                fn () => app(PaymentService::class)->recordOfflinePayment(auth()->user(), $pending($record)),
                'Payment recorded',
            ));
    }
}
