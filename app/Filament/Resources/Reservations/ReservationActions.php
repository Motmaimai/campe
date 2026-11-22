<?php

declare(strict_types=1);

namespace App\Filament\Resources\Reservations;

use App\Data\StayPeriod;
use App\Enums\Payment\PaymentMethod;
use App\Enums\Reservation\ReservationStatus;
use App\Enums\Reservation\StayChargeKind;
use App\Enums\User\Permission;
use App\Filament\Support\DomainAction;
use App\Models\Reservation;
use App\Services\Payment\PaymentService;
use App\Services\Reservation\BookingPolicyService;
use App\Services\Reservation\ReservationService;
use App\Services\Reservation\RoomInventoryService;
use App\Services\Stay\FolioService;
use App\Services\Stay\StayChargeService;
use App\Support\Money;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;

/** Front-desk operations shared by the table and the reservation page. Each calls a Service. */
final class ReservationActions
{
    /** @return list<Action> */
    public static function all(): array
    {
        return [self::checkIn(), self::checkOut(), self::recordPayment(), ...self::secondary(withPayment: false)];
    }

    /** @return list<Action> */
    public static function secondary(bool $withPayment = true): array
    {
        return array_values(array_filter([
            $withPayment ? self::recordPayment() : null,
            self::addCharge(), self::assignUnits(), self::invoice(), self::noShow(), self::cancel(),
        ]));
    }

    private static function balance(Reservation $record): Money
    {
        return app(FolioService::class)->for($record)->balance;
    }

    public static function checkIn(): Action
    {
        return Action::make('check_in')
            ->label('Nhận phòng')->icon('heroicon-o-key')->color('success')
            ->visible(fn (Reservation $record) => $record->status === ReservationStatus::Confirmed && auth()->user()->can('checkIn', $record))
            ->requiresConfirmation()
            ->modalHeading(fn (Reservation $record) => 'Nhận phòng · '.$record->code)
            ->modalDescription(fn (Reservation $record) => collect([
                'Khách: '.($record->checkin_details['guest_name'] ?? $record->guest_name).' · '.$record->guests.' khách.',
                $record->checkin_requested_at ? 'Khách đã làm thủ tục online — đối chiếu giấy tờ tùy thân.' : 'Vui lòng đối chiếu giấy tờ tùy thân của khách.',
                ($b = self::balance($record))->isZero() ? 'Đã thanh toán đủ.' : 'Còn phải thu: '.$b->format().'.',
                'Nếu chưa gán chỗ, hệ thống tự gán chỗ còn trống.',
            ])->join(' '))
            ->modalSubmitActionLabel('Xác nhận nhận phòng')
            ->action(fn (Reservation $record) => DomainAction::run(
                fn () => app(ReservationService::class)->checkIn(auth()->user(), $record),
                'Khách đã nhận phòng',
            ));
    }

    public static function checkOut(): Action
    {
        return Action::make('check_out')
            ->label('Trả phòng')->icon('heroicon-o-arrow-right-start-on-rectangle')->color('primary')
            ->visible(fn (Reservation $record) => $record->status === ReservationStatus::CheckedIn && auth()->user()->can('checkIn', $record))
            ->modalHeading(fn (Reservation $record) => 'Trả phòng · '.$record->code)
            ->modalDescription(fn (Reservation $record) => ($b = self::balance($record))->isZero()
                ? 'Hồ sơ đã thanh toán đủ. Kiểm tra phòng rồi xác nhận trả phòng.'
                : 'Khách còn phải thanh toán '.$b->format().'. Hãy ghi nhận khoản thu trước khi trả phòng.')
            ->schema(fn (Reservation $record) => self::balance($record)->isZero() || ! auth()->user()->hasPermission(Permission::PaymentsRecordOffline) ? [] : [
                Toggle::make('allow_outstanding')->label('Vẫn cho trả phòng khi còn nợ (ghi nhật ký)')->default(false),
            ])
            ->modalSubmitActionLabel('Xác nhận trả phòng')
            ->action(fn (Reservation $record, array $data) => DomainAction::run(
                fn () => app(ReservationService::class)->checkOut(auth()->user(), $record, (bool) ($data['allow_outstanding'] ?? false)),
                'Khách đã trả phòng',
            ));
    }

    public static function recordPayment(): Action
    {
        return Action::make('record_payment')
            ->label('Ghi nhận thanh toán')->icon('heroicon-o-banknotes')->color('success')
            ->visible(fn (Reservation $record) => in_array($record->status, [ReservationStatus::PendingPayment, ReservationStatus::Confirmed, ReservationStatus::CheckedIn, ReservationStatus::CheckedOut], true)
                && auth()->user()->hasPermission(Permission::PaymentsRecordOffline) && auth()->user()->canAccessBranch($record->branch_id)
                && ! self::balance($record)->isZero())
            ->modalHeading('Ghi nhận khoản đã thu')
            ->modalDescription(fn (Reservation $record) => 'Còn phải thu: '.self::balance($record)->format().'. Chỉ ghi nhận khi tiền đã thực sự về (tiền mặt trong két hoặc giao dịch có trên sao kê).')
            ->fillForm(fn (Reservation $record) => ['amount' => (string) intdiv(self::balance($record)->minor, 100), 'method' => PaymentMethod::PayAtBranch->value])
            ->schema([
                TextInput::make('amount')->label('Số tiền (₫)')->required()->numeric()->minValue(1000)->step(1000),
                Select::make('method')->label('Hình thức')->required()->options([
                    PaymentMethod::PayAtBranch->value => 'Tiền mặt / quẹt thẻ tại quầy',
                    PaymentMethod::BankTransfer->value => 'Chuyển khoản ngân hàng',
                    PaymentMethod::VietQr->value => 'VietQR',
                ]),
                TextInput::make('note')->label('Ghi chú')->maxLength(255)->placeholder('VD: số biên lai, 4 số cuối thẻ'),
            ])
            ->action(fn (Reservation $record, array $data) => DomainAction::run(
                fn () => app(PaymentService::class)->recordDeskPayment(auth()->user(), $record, Money::of((string) (int) $data['amount']), PaymentMethod::from($data['method']), $data['note'] ?? null),
                'Đã ghi nhận thanh toán',
            ));
    }

    public static function addCharge(): Action
    {
        return Action::make('add_charge')
            ->label('Thêm phụ phí / giảm giá')->icon('heroicon-o-plus-circle')->color('gray')
            ->visible(fn (Reservation $record) => in_array($record->status, [ReservationStatus::Confirmed, ReservationStatus::CheckedIn], true) && auth()->user()->can('manage', $record))
            ->schema([
                Select::make('kind')->label('Loại')->options(StayChargeKind::class)->default(StayChargeKind::Charge->value)->required(),
                TextInput::make('description')->label('Nội dung')->required()->maxLength(160)->placeholder('VD: Củi đốt lửa trại, trả phòng muộn'),
                TextInput::make('quantity')->label('Số lượng')->numeric()->default(1)->minValue(1)->maxValue(99)->required(),
                TextInput::make('unit_price')->label('Đơn giá (₫)')->numeric()->minValue(1000)->step(1000)->required(),
            ])
            ->action(fn (Reservation $record, array $data) => DomainAction::run(
                fn () => app(StayChargeService::class)->add(auth()->user(), $record, StayChargeKind::from($data['kind']), $data['description'], (int) $data['quantity'], Money::of((string) (int) $data['unit_price'])),
                'Đã cập nhật chi phí lưu trú',
            ));
    }

    public static function assignUnits(): Action
    {
        return Action::make('assign_units')
            ->label('Gán chỗ')->icon('heroicon-o-home-modern')->color('gray')
            ->visible(fn (Reservation $record) => in_array($record->status, [ReservationStatus::PendingPayment, ReservationStatus::Confirmed, ReservationStatus::CheckedIn], true)
                && auth()->user()->can('manage', $record))
            ->fillForm(fn (Reservation $record) => ['units' => $record->units()->pluck('accommodation_units.id')->all()])
            ->schema(fn (Reservation $record) => [
                Select::make('units')
                    ->label("Chọn {$record->quantity} chỗ")
                    ->multiple()->required()
                    ->maxItems($record->quantity)->minItems($record->quantity)
                    ->options(fn () => app(RoomInventoryService::class)
                        ->freeUnits($record->accommodationType, StayPeriod::fromStored($record->check_in, $record->check_out), $record->id)
                        ->pluck('name', 'id')),
            ])
            ->action(fn (Reservation $record, array $data) => DomainAction::run(
                fn () => app(ReservationService::class)->assignUnits(auth()->user(), $record, array_map('intval', $data['units'])),
                'Đã gán chỗ',
            ));
    }

    public static function invoice(): Action
    {
        return Action::make('invoice')
            ->label('Xuất hóa đơn (PDF)')->icon('heroicon-o-printer')->color('gray')
            ->visible(fn (Reservation $record) => ! in_array($record->status, [ReservationStatus::Expired], true))
            ->url(fn (Reservation $record) => route('invoices.show', ['stay', $record->code]), shouldOpenInNewTab: true);
    }

    public static function noShow(): Action
    {
        return Action::make('no_show')
            ->label('Đánh dấu không đến')->icon('heroicon-o-user-minus')->color('warning')
            ->visible(fn (Reservation $record) => $record->status === ReservationStatus::Confirmed && auth()->user()->can('manage', $record))
            ->requiresConfirmation()
            ->action(fn (Reservation $record) => DomainAction::run(
                fn () => app(ReservationService::class)->markNoShow(auth()->user(), $record),
                'Đã đánh dấu không đến',
            ));
    }

    public static function cancel(): Action
    {
        return Action::make('cancel')
            ->label('Hủy đặt chỗ')->icon('heroicon-o-x-circle')->color('danger')
            ->visible(fn (Reservation $record) => in_array($record->status, [ReservationStatus::PendingPayment, ReservationStatus::Confirmed], true)
                && auth()->user()->can('manage', $record))
            ->schema([Textarea::make('reason')->label('Lý do')->required()->maxLength(255)])
            ->modalDescription(function (Reservation $record): string {
                $estimate = app(BookingPolicyService::class)->cancellationEstimate($record);

                return $estimate === null
                    ? 'Chỗ được nhả ngay. Hoàn tiền đã thu (nếu có) tại mục Thanh toán.'
                    : 'Phí dự kiến '.format_money($estimate['fee']).'. Đã thu '.format_money($estimate['paid'])
                        .'. Hoàn đề xuất '.format_money($estimate['suggested_refund']).'. Xác nhận khoản hoàn tại mục Thanh toán.';
            })
            ->action(fn (Reservation $record, array $data) => DomainAction::run(
                fn () => app(ReservationService::class)->cancel($record, auth()->user(), $data['reason']),
                'Đã hủy đặt chỗ',
            ));
    }
}
