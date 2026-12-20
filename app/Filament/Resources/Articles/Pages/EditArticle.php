<?php

declare(strict_types=1);

namespace App\Filament\Resources\Articles\Pages;

use App\Enums\Content\ArticleStatus;
use App\Exceptions\Domain\DomainException;
use App\Filament\Resources\Articles\ArticleResource;
use App\Filament\Support\DomainAction;
use App\Models\Article;
use App\Services\Content\ArticleService;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;

/** Status changes are actions that call ArticleService; the form never edits `status`. */
class EditArticle extends EditRecord
{
    protected static string $resource = ArticleResource::class;

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var Article $record */
        try {
            return app(ArticleService::class)->update(auth()->user(), $record, $data);
        } catch (DomainException $e) {
            Notification::make()->title('Chưa lưu được')->body($e->getMessage())->danger()->send();

            throw new Halt;
        }
    }

    public function getSubheading(): ?string
    {
        /** @var Article $record */
        $record = $this->getRecord();
        $tz = config('campe.display_timezone');

        return match (true) {
            $record->status === ArticleStatus::Scheduled && ! $record->isLive() => 'Đã lên lịch đăng lúc '.$record->published_at?->timezone($tz)->format('H:i d/m/Y'),
            $record->isLive() => 'Đang hiển thị công khai từ '.$record->published_at?->timezone($tz)->format('H:i d/m/Y'),
            default => $record->status->getLabel().' — chưa hiển thị công khai',
        };
    }

    protected function getHeaderActions(): array
    {
        $service = fn (): ArticleService => app(ArticleService::class);
        $status = fn (): ArticleStatus => $this->getRecord()->status;

        return [
            Action::make('preview')->label('Xem trước')->icon('heroicon-o-eye')->color('gray')
                ->url(fn () => route('articles.show', $this->getRecord()), shouldOpenInNewTab: true),
            Action::make('publish')->label('Xuất bản ngay')->icon('heroicon-o-paper-airplane')
                ->visible(fn () => $status()->canTransitionTo(ArticleStatus::Published) && $status() !== ArticleStatus::Published)
                ->requiresConfirmation()->modalDescription('Lưu các thay đổi trước khi xuất bản. Bài sẽ hiển thị công khai ngay.')
                ->action(fn () => $this->afterStatus(DomainAction::run(fn () => $service()->publish(auth()->user(), $this->getRecord()), 'Đã xuất bản bài viết'))),
            Action::make('schedule')->label('Lên lịch')->icon('heroicon-o-clock')->color('info')
                ->visible(fn () => $status()->canTransitionTo(ArticleStatus::Scheduled))
                ->schema([DateTimePicker::make('published_at')->label('Thời điểm đăng')->required()->seconds(false)
                    ->timezone(config('campe.display_timezone'))->minDate(now())])
                ->action(fn (array $data) => $this->afterStatus(DomainAction::run(
                    fn () => $service()->schedule(auth()->user(), $this->getRecord(), CarbonImmutable::parse($data['published_at'])),
                    'Đã lên lịch đăng bài',
                ))),
            ActionGroup::make([
                Action::make('unpublish')->label('Chuyển về nháp')->icon('heroicon-o-arrow-uturn-left')
                    ->visible(fn () => $status() !== ArticleStatus::Draft && $status()->canTransitionTo(ArticleStatus::Draft))
                    ->requiresConfirmation()
                    ->action(fn () => $this->afterStatus(DomainAction::run(fn () => $service()->unpublish(auth()->user(), $this->getRecord()), 'Đã chuyển về nháp'))),
                Action::make('archive')->label('Lưu trữ')->icon('heroicon-o-archive-box')
                    ->visible(fn () => $status()->canTransitionTo(ArticleStatus::Archived))
                    ->requiresConfirmation()
                    ->action(fn () => $this->afterStatus(DomainAction::run(fn () => $service()->archive(auth()->user(), $this->getRecord()), 'Đã lưu trữ bài viết'))),
                DeleteAction::make()
                    ->visible(fn () => in_array($status(), [ArticleStatus::Draft, ArticleStatus::Archived], true))
                    ->using(fn (Article $record): bool => DomainAction::run(fn () => $service()->delete(auth()->user(), $record), 'Đã xóa bài viết'))
                    ->successNotification(null),
            ]),
        ];
    }

    private function afterStatus(bool $ok): void
    {
        if ($ok) {
            $this->getRecord()->refresh();
        }
    }
}
