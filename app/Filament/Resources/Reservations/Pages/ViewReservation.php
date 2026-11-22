<?php

declare(strict_types=1);

namespace App\Filament\Resources\Reservations\Pages;

use App\Filament\Resources\Reservations\ReservationActions;
use App\Filament\Resources\Reservations\ReservationResource;
use App\Models\AuditLog;
use App\Models\Payment;
use App\Models\Reservation;
use App\Services\Stay\FolioService;
use Filament\Actions\ActionGroup;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Components\Attributes\Unexposed;

class ViewReservation extends ViewRecord
{
    protected static string $resource = ReservationResource::class;

    #[Unexposed]
    public function getTitle(): string
    {
        return 'Đặt chỗ '.$this->getRecord()->code;
    }

    #[Unexposed]
    public function content(Schema $schema): Schema
    {
        return $schema->components([
            View::make('filament.details.reservation')->viewData(function (): array {
                /** @var Reservation $reservation */
                $reservation = $this->getRecord();
                $reservation->loadMissing(['branch', 'accommodationType', 'units']);
                $folio = app(FolioService::class)->for($reservation);
                $user = auth()->user();

                return [
                    'reservation' => $reservation,
                    'folio' => $folio,
                    'handover' => ReservationResource::handoverSummary($reservation),
                    'payments' => $user->can('viewAny', Payment::class)
                        ? $reservation->payments()->with('recordedBy:id,name')->limit(11)->get()
                        : null,
                    'assignment' => $user->can('viewAny', AuditLog::class)
                        ? AuditLog::query()->forUserScope($user)
                            ->where('branch_id', $reservation->branch_id)
                            ->whereMorphedTo('auditable', $reservation)
                            ->where('action', 'reservation.units_assigned')
                            ->with('user:id,name')->latest('id')->first()
                        : null,
                ];
            }),
            $this->getRelationManagersContentComponent(),
        ]);
    }

    protected function getHeaderActions(): array
    {
        $actions = array_map(
            fn ($action) => $action->after(fn () => $this->getRecord()->refresh()),
            ReservationActions::all(),
        );

        return [
            ...array_slice($actions, 0, 3),
            ActionGroup::make(array_slice($actions, 3))->label('Thao tác khác')->button(),
        ];
    }
}
