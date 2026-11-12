<?php

declare(strict_types=1);

namespace App\Filament\Resources\EmailLogs;

use App\Enums\Email\EmailStatus;
use App\Filament\NavigationGroup;
use App\Filament\Resources\EmailLogs\Pages\ListEmailLogs;
use App\Filament\Support\DomainAction;
use App\Filament\Support\SentenceCaseLabels;
use App\Models\EmailLog;
use App\Models\EmailTemplate;
use App\Services\Notification\EmailService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/** Delivery history with retry. Scoped to the viewer's branches. */
class EmailLogResource extends Resource
{
    use SentenceCaseLabels;

    protected static ?string $model = EmailLog::class;

    protected static ?string $modelLabel = 'email đã gửi';

    protected static ?string $pluralModelLabel = 'lịch sử gửi email';

    protected static ?string $navigationLabel = 'Lịch sử gửi email';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedInboxStack;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Communication;

    protected static ?int $navigationSort = 2;

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->forUserScope(auth()->user());
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->poll('30s')
            ->columns([
                TextColumn::make('created_at')->label('Thời gian')->dateTime('H:i d/m/Y', config('campe.display_timezone'))->sortable(),
                TextColumn::make('template_key')->label('Mẫu')
                    ->formatStateUsing(fn (string $state) => EmailTemplate::query()->where('key', $state)->value('name') ?? $state)
                    ->description(fn (EmailLog $record) => $record->subject_line),
                TextColumn::make('recipient')->label('Người nhận')->searchable(),
                TextColumn::make('status')->label('Trạng thái')->badge(),
                IconColumn::make('is_test')->label('Gửi thử')->boolean()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('attempts')->label('Lần gửi')->numeric()->toggleable(),
                TextColumn::make('error')->label('Lỗi')->limit(60)->color('danger')->toggleable(),
            ])
            ->filters([
                SelectFilter::make('status')->label('Trạng thái')->options(EmailStatus::class),
                SelectFilter::make('template_key')->label('Mẫu')->options(fn () => EmailTemplate::query()->pluck('name', 'key')),
            ])
            ->recordActions([
                Action::make('retry')->label('Gửi lại')->icon(Heroicon::OutlinedArrowPath)
                    ->visible(fn (EmailLog $record) => in_array($record->status, [EmailStatus::Failed, EmailStatus::Skipped], true))
                    ->requiresConfirmation()
                    ->action(fn (EmailLog $record) => DomainAction::run(
                        fn () => app(EmailService::class)->retry(auth()->user(), $record),
                        'Đã đưa email vào hàng đợi gửi lại',
                    )),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListEmailLogs::route('/')];
    }
}
