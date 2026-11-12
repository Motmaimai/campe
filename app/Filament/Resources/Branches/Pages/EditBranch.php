<?php

declare(strict_types=1);

namespace App\Filament\Resources\Branches\Pages;

use App\Enums\Branch\BranchStatus;
use App\Filament\Resources\Branches\BranchResource;
use App\Filament\Support\DomainAction;
use App\Models\Branch;
use App\Services\Branch\BranchService;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditBranch extends EditRecord
{
    protected static string $resource = BranchResource::class;

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var Branch $record */
        return app(BranchService::class)->update(auth()->user(), $record, $data);
    }

    protected function getHeaderActions(): array
    {
        $statusAction = fn (BranchStatus $status, string $label, string $color) => Action::make('status_'.$status->value)
            ->label($label)
            ->color($color)
            ->requiresConfirmation()
            ->visible(fn (Branch $record) => $record->status !== $status && auth()->user()->can('changeStatus', $record))
            ->action(function (Branch $record) use ($status): void {
                DomainAction::run(fn () => app(BranchService::class)->changeStatus(auth()->user(), $record, $status), "Chi nhánh chuyển sang: {$status->getLabel()}");
                $this->refreshFormData(['status']);
            });

        return [
            Action::make('view_public')
                ->label('Xem trang công khai')
                ->icon('heroicon-o-arrow-top-right-on-square')
                ->color('gray')
                ->url(fn (Branch $record) => route('branches.show', $record), shouldOpenInNewTab: true)
                ->visible(fn (Branch $record) => $record->status->isPubliclyVisible()),
            ActionGroup::make([
                $statusAction(BranchStatus::Active, 'Kích hoạt', 'success'),
                $statusAction(BranchStatus::TemporarilyClosed, 'Tạm đóng cửa', 'warning'),
                $statusAction(BranchStatus::Inactive, 'Vô hiệu hóa', 'danger'),
                $statusAction(BranchStatus::Draft, 'Chuyển về bản nháp', 'gray'),
            ])->label('Trạng thái')->icon('heroicon-o-signal')->button()->color('gray'),
        ];
    }
}
