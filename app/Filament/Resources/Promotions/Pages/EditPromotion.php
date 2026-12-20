<?php

declare(strict_types=1);

namespace App\Filament\Resources\Promotions\Pages;

use App\Exceptions\Domain\DomainException;
use App\Filament\Resources\Promotions\PromotionResource;
use App\Filament\Support\DomainAction;
use App\Models\Promotion;
use App\Services\Promotion\PromotionManager;
use Filament\Actions\DeleteAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;

class EditPromotion extends EditRecord
{
    protected static string $resource = PromotionResource::class;

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var Promotion $record */
        try {
            return app(PromotionManager::class)->update(auth()->user(), $record, $data);
        } catch (DomainException $e) {
            Notification::make()->title('Chưa lưu được')->body($e->getMessage())->danger()->send();

            throw new Halt;
        }
    }

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()
                ->visible(fn (Promotion $record) => $record->used_count === 0 && auth()->user()->can('delete', $record))
                ->using(fn (Promotion $record): bool => DomainAction::run(fn () => app(PromotionManager::class)->delete(auth()->user(), $record), 'Đã xóa khuyến mãi'))
                ->successNotification(null),
        ];
    }
}
