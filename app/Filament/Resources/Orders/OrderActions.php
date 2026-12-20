<?php

declare(strict_types=1);

namespace App\Filament\Resources\Orders;

use App\Enums\Order\OrderStatus;
use App\Enums\Payment\PaymentMethod;
use App\Enums\Payment\PaymentStatus;
use App\Filament\Support\DomainAction;
use App\Models\Order;
use App\Services\Inventory\FoodInventory;
use App\Services\Order\OrderService;
use App\Services\Payment\PaymentService;
use Filament\Actions\Action;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Textarea;

/** Order fulfilment actions; every transition goes through OrderService. */
final class OrderActions
{
    /** @return list<Action> */
    public static function all(): array
    {
        return [self::advance(), self::recordPayment(), self::invoice(), self::reject(), self::cancel()];
    }

    public static function invoice(): Action
    {
        return Action::make('invoice')->label('In hóa đơn')->icon('heroicon-o-printer')->color('gray')
            ->url(fn (Order $record) => route('invoices.show', ['order', $record->code]), shouldOpenInNewTab: true);
    }

    public static function advance(): Action
    {
        return Action::make('advance')
            ->label(fn (Order $record) => match ($record->status->nextFulfilmentStep()) {
                OrderStatus::Confirmed => 'Xác nhận',
                OrderStatus::Preparing => 'Bắt đầu chuẩn bị',
                OrderStatus::Ready => 'Sẵn sàng phục vụ',
                OrderStatus::Completed => 'Hoàn thành',
                default => 'Chuyển bước',
            })
            ->icon('heroicon-o-arrow-right-circle')
            ->color('primary')
            ->button()
            ->visible(fn (Order $record) => $record->status->nextFulfilmentStep() !== null && auth()->user()->can('process', $record))
            ->action(fn (Order $record) => DomainAction::run(
                fn () => app(OrderService::class)->transition(auth()->user(), $record, $record->status->nextFulfilmentStep()),
                "Đã cập nhật đơn {$record->code}",
            ));
    }

    public static function reject(): Action
    {
        return Action::make('reject')
            ->label('Từ chối')->icon('heroicon-o-no-symbol')->color('danger')
            ->visible(fn (Order $record) => $record->status === OrderStatus::Pending && auth()->user()->can('process', $record))
            ->schema([Textarea::make('reason')->label('Lý do')->required()->maxLength(255)->placeholder('VD: Hết sữa yến mạch')])
            ->action(fn (Order $record, array $data) => DomainAction::run(
                fn () => app(OrderService::class)->transition(auth()->user(), $record, OrderStatus::Rejected, $data['reason']),
                'Đã từ chối đơn',
            ));
    }

    public static function cancel(): Action
    {
        return Action::make('cancel')
            ->label('Hủy đơn')->icon('heroicon-o-x-circle')->color('danger')
            ->visible(fn (Order $record) => $record->status->canTransitionTo(OrderStatus::Cancelled)
                && $record->status !== OrderStatus::Pending
                && auth()->user()->can('process', $record))
            ->schema([
                Textarea::make('reason')->label('Lý do')->required()->maxLength(255),
                self::preparedChoice(),
            ])
            ->action(fn (Order $record, array $data) => DomainAction::run(
                fn () => app(OrderService::class)->transition(auth()->user(), $record, OrderStatus::Cancelled, $data['reason'], isset($data['prepared']) ? $data['prepared'] === 'yes' : null),
                'Đã hủy đơn',
            ));
    }

    public static function recordPayment(): Action
    {
        $pending = fn (Order $record) => $record->payments()->where('status', PaymentStatus::Pending)
            ->whereIn('method', [PaymentMethod::PayAtBranch, PaymentMethod::VietQr])->first();

        return Action::make('record_payment')
            ->label(fn (Order $record) => $pending($record)?->method === PaymentMethod::VietQr ? 'Đã nhận chuyển khoản VietQR' : 'Đã thu tại quầy')->icon('heroicon-o-banknotes')->color('success')
            ->visible(fn (Order $record) => ($p = $pending($record)) !== null && auth()->user()->can('recordOffline', $p))
            ->requiresConfirmation()
            ->modalDescription(fn (Order $record) => $pending($record)?->method === PaymentMethod::VietQr
                ? 'Xác nhận khoản chuyển VietQR '.format_money($record->total).' với nội dung '.$pending($record)?->reference.' đã có trên sao kê ngân hàng.'
                : 'Xác nhận đã thu '.format_money($record->total).' tại quầy.')
            ->action(fn (Order $record) => DomainAction::run(
                fn () => app(PaymentService::class)->recordOfflinePayment(auth()->user(), $pending($record)),
                'Đã ghi nhận thanh toán',
            ));
    }

    /** Asked only when the order already issued ingredients (it reached "Đang pha"). */
    public static function preparedChoice(): Radio
    {
        return Radio::make('prepared')->label('Đồ đã pha chưa?')
            ->options([
                'yes' => 'Đã pha, phải đổ bỏ (ghi hao hụt)',
                'no' => 'Chưa dùng nguyên liệu (hoàn lại kho)',
            ])
            ->default('yes')->required()
            ->visible(fn (?Order $record) => $record !== null && app(FoodInventory::class)->wasIssued($record));
    }
}
