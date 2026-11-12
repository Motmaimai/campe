<?php

declare(strict_types=1);

namespace App\Filament\Resources\Reservations;

use App\Data\StayPeriod;
use App\Enums\Payment\PaymentMethod;
use App\Enums\Payment\PaymentStatus;
use App\Enums\Reservation\ReservationStatus;
use App\Filament\Support\DomainAction;
use App\Models\Reservation;
use App\Services\Payment\PaymentService;
use App\Services\Reservation\ReservationService;
use App\Services\Reservation\RoomInventoryService;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;

/** Reservation operations shared by the table and the view page. Each calls ReservationService. */
final class ReservationActions
{
    /** @return list<Action> */
    public static function all(): array
    {
        return [self::checkIn(), self::checkOut(), self::assignUnits(), self::recordPayment(), self::noShow(), self::cancel()];
    }

    public static function checkIn(): Action
    {
        return Action::make('check_in')
            ->label('Check in')->icon('heroicon-o-arrow-down-on-square')->color('success')
            ->visible(fn (Reservation $record) => $record->status === ReservationStatus::Confirmed && auth()->user()->can('checkIn', $record))
            ->requiresConfirmation()
            ->modalDescription('Free units are assigned automatically if none are assigned yet.')
            ->action(fn (Reservation $record) => DomainAction::run(
                fn () => app(ReservationService::class)->checkIn(auth()->user(), $record),
                'Guest checked in',
            ));
    }

    public static function checkOut(): Action
    {
        return Action::make('check_out')
            ->label('Check out')->icon('heroicon-o-arrow-up-on-square')->color('gray')
            ->visible(fn (Reservation $record) => $record->status === ReservationStatus::CheckedIn && auth()->user()->can('checkIn', $record))
            ->requiresConfirmation()
            ->action(fn (Reservation $record) => DomainAction::run(
                fn () => app(ReservationService::class)->checkOut(auth()->user(), $record),
                'Guest checked out',
            ));
    }

    public static function assignUnits(): Action
    {
        return Action::make('assign_units')
            ->label('Assign units')->icon('heroicon-o-key')->color('gray')
            ->visible(fn (Reservation $record) => in_array($record->status, [ReservationStatus::PendingPayment, ReservationStatus::Confirmed, ReservationStatus::CheckedIn], true)
                && auth()->user()->can('manage', $record))
            ->fillForm(fn (Reservation $record) => ['units' => $record->units()->pluck('accommodation_units.id')->all()])
            ->schema(fn (Reservation $record) => [
                Select::make('units')
                    ->label("Select {$record->quantity} unit(s)")
                    ->multiple()
                    ->required()
                    ->maxItems($record->quantity)
                    ->minItems($record->quantity)
                    ->options(fn () => app(RoomInventoryService::class)
                        ->freeUnits($record->accommodationType, StayPeriod::fromStored($record->check_in, $record->check_out), $record->id)
                        ->pluck('name', 'id')),
            ])
            ->action(fn (Reservation $record, array $data) => DomainAction::run(
                fn () => app(ReservationService::class)->assignUnits(auth()->user(), $record, array_map('intval', $data['units'])),
                'Units assigned',
            ));
    }

    public static function recordPayment(): Action
    {
        $pending = fn (Reservation $record) => $record->payments()
            ->where('status', PaymentStatus::Pending)
            ->whereIn('method', [PaymentMethod::PayAtBranch, ...PaymentMethod::transferMethods()])
            ->first();

        return Action::make('record_payment')
            ->label('Record payment received')->icon('heroicon-o-banknotes')->color('success')
            ->visible(fn (Reservation $record) => ($payment = $pending($record)) !== null && auth()->user()->can('recordOffline', $payment))
            ->requiresConfirmation()
            ->modalDescription(fn (Reservation $record) => 'Confirm that '.format_money($pending($record)?->amount).' was received ('.$pending($record)?->method->getLabel().', reference '.$pending($record)?->reference.').')
            ->action(fn (Reservation $record) => DomainAction::run(
                fn () => app(PaymentService::class)->recordOfflinePayment(auth()->user(), $pending($record)),
                'Payment recorded',
            ));
    }

    public static function noShow(): Action
    {
        return Action::make('no_show')
            ->label('Mark no-show')->icon('heroicon-o-user-minus')->color('warning')
            ->visible(fn (Reservation $record) => $record->status === ReservationStatus::Confirmed && auth()->user()->can('manage', $record))
            ->requiresConfirmation()
            ->action(fn (Reservation $record) => DomainAction::run(
                fn () => app(ReservationService::class)->markNoShow(auth()->user(), $record),
                'Marked as no-show',
            ));
    }

    public static function cancel(): Action
    {
        return Action::make('cancel')
            ->label('Cancel')->icon('heroicon-o-x-circle')->color('danger')
            ->visible(fn (Reservation $record) => in_array($record->status, [ReservationStatus::PendingPayment, ReservationStatus::Confirmed], true)
                && auth()->user()->can('manage', $record))
            ->schema([Textarea::make('reason')->required()->maxLength(255)])
            ->modalDescription('Inventory is released immediately. Refund any captured payment from Payments.')
            ->action(fn (Reservation $record, array $data) => DomainAction::run(
                fn () => app(ReservationService::class)->cancel($record, auth()->user(), $data['reason']),
                'Reservation cancelled',
            ));
    }
}
