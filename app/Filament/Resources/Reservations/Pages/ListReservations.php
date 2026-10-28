<?php

declare(strict_types=1);

namespace App\Filament\Resources\Reservations\Pages;

use App\Enums\Reservation\ReservationStatus;
use App\Filament\Resources\Reservations\ReservationResource;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListReservations extends ListRecords
{
    protected static string $resource = ReservationResource::class;

    public function getTabs(): array
    {
        $today = now(config('campe.display_timezone'))->toDateString();

        return [
            'upcoming' => Tab::make('Upcoming')->modifyQueryUsing(fn (Builder $query) => $query
                ->whereIn('status', [ReservationStatus::Confirmed, ReservationStatus::PendingPayment])
                ->where('check_out', '>', $today)),
            'arrivals' => Tab::make('Arriving today')->modifyQueryUsing(fn (Builder $query) => $query
                ->where('status', ReservationStatus::Confirmed)->where('check_in', $today)),
            'in_house' => Tab::make('In house')->modifyQueryUsing(fn (Builder $query) => $query->where('status', ReservationStatus::CheckedIn)),
            'awaiting_payment' => Tab::make('Awaiting payment')->modifyQueryUsing(fn (Builder $query) => $query->where('status', ReservationStatus::PendingPayment)),
            'all' => Tab::make('All'),
        ];
    }
}
