<?php

declare(strict_types=1);

namespace App\Filament\Resources\TelegramMessages;

use App\Enums\Email\EmailStatus;
use App\Enums\Notification\ActivityEvent;
use App\Filament\NavigationGroup;
use App\Filament\Resources\TelegramMessages\Pages\ListTelegramMessages;
use App\Filament\Support\DomainAction;
use App\Filament\Support\SentenceCaseLabels;
use App\Models\TelegramMessage;
use App\Services\Notification\TelegramService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class TelegramMessageResource extends Resource
{
    use SentenceCaseLabels;

    protected static ?string $model = TelegramMessage::class;

    protected static ?string $modelLabel = 'tin nhắn Telegram';

    protected static ?string $pluralModelLabel = 'lịch sử Telegram';

    protected static ?string $navigationLabel = 'Lịch sử Telegram';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClock;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Communication;

    protected static ?int $navigationSort = 4;

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->forUserScope(auth()->user())->with('channel:id,name');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->poll('30s')
            ->columns([
                TextColumn::make('created_at')->label('Thời gian')->dateTime('H:i d/m/Y', config('campe.display_timezone'))->sortable(),
                TextColumn::make('event')->label('Sự kiện')
                    ->formatStateUsing(fn (string $state) => ActivityEvent::tryFrom($state)?->getLabel() ?? 'Tin nhắn thử'),
                TextColumn::make('channel.name')->label('Kênh'),
                TextColumn::make('status')->label('Trạng thái')->badge(),
                TextColumn::make('attempts')->label('Lần gửi')->numeric()->toggleable(),
                TextColumn::make('error')->label('Lỗi')->limit(60)->color('danger'),
            ])
            ->filters([
                SelectFilter::make('status')->label('Trạng thái')->options(EmailStatus::class),
            ])
            ->recordActions([
                Action::make('retry')->label('Gửi lại')->icon(Heroicon::OutlinedArrowPath)
                    ->visible(fn (TelegramMessage $record) => $record->status === EmailStatus::Failed && auth()->user()->isSuperAdmin())
                    ->requiresConfirmation()
                    ->action(fn (TelegramMessage $record) => DomainAction::run(
                        fn () => app(TelegramService::class)->retry(auth()->user(), $record),
                        'Đã đưa tin nhắn vào hàng đợi gửi lại',
                    )),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListTelegramMessages::route('/')];
    }
}
