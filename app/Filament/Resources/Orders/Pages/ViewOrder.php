<?php

declare(strict_types=1);

namespace App\Filament\Resources\Orders\Pages;

use App\Filament\Resources\Orders\OrderActions;
use App\Filament\Resources\Orders\OrderResource;
use App\Models\Order;
use App\Models\Payment;
use App\Services\Payment\PaymentService;
use App\Services\Stay\FolioService;
use Filament\Actions\ActionGroup;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Components\Attributes\Unexposed;

class ViewOrder extends ViewRecord
{
    protected static string $resource = OrderResource::class;

    #[Unexposed]
    public function getTitle(): string
    {
        return 'Đơn đồ uống '.$this->getRecord()->code;
    }

    #[Unexposed]
    public function content(Schema $schema): Schema
    {
        return $schema->components([
            View::make('filament.details.order')->viewData(function (): array {
                /** @var Order $order */
                $order = $this->getRecord();
                $order->loadMissing([
                    'branch', 'items.modifiers', 'items.product:id,image_path', 'reservation', 'createdBy:id,name',
                    'qrServiceLocation' => fn ($query) => $query->forUserScope(auth()->user()),
                ]);
                $folio = app(FolioService::class);
                $amounts = $order->isChargedToStay() ? null : app(PaymentService::class)->orderAmounts($order);

                return [
                    'order' => $order,
                    'status' => $folio->orderStatus($order),
                    'paid' => $amounts['paid'] ?? null,
                    'balance' => $amounts['balance'] ?? null,
                    'payments' => auth()->user()->can('viewAny', Payment::class)
                        ? $order->payments()->with('recordedBy:id,name')->limit(11)->get()
                        : null,
                ];
            }),
            $this->getRelationManagersContentComponent(),
        ]);
    }

    protected function getHeaderActions(): array
    {
        [$advance, $payment, $invoice, $reject, $cancel] = array_map(
            fn ($action) => $action->after(fn () => $this->getRecord()->refresh()),
            OrderActions::all(),
        );

        return [$advance, $payment, ActionGroup::make([$invoice, $reject, $cancel])->label('Thao tác khác')->button()];
    }
}
