<?php

declare(strict_types=1);

namespace App\Filament\Resources\TelegramChannels;

use App\Enums\Notification\ActivityEvent;
use App\Exceptions\Domain\DomainException;
use App\Filament\NavigationGroup;
use App\Filament\Resources\TelegramChannels\Pages\CreateTelegramChannel;
use App\Filament\Resources\TelegramChannels\Pages\EditTelegramChannel;
use App\Filament\Resources\TelegramChannels\Pages\ListTelegramChannels;
use App\Filament\Support\BranchPicker;
use App\Filament\Support\DomainAction;
use App\Filament\Support\SentenceCaseLabels;
use App\Models\Branch;
use App\Models\TelegramChannel;
use App\Services\Notification\TelegramService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

/** Telegram bots/chats that receive staff notifications (Super Admin). */
class TelegramChannelResource extends Resource
{
    use SentenceCaseLabels;

    protected static ?string $model = TelegramChannel::class;

    protected static ?string $modelLabel = 'kênh Telegram';

    protected static ?string $pluralModelLabel = 'kênh Telegram';

    protected static ?string $navigationLabel = 'Telegram';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChatBubbleLeftRight;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Communication;

    protected static ?int $navigationSort = 3;

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(3)->components([
            Section::make('Kết nối')->columnSpan(2)->columns(2)->schema([
                TextInput::make('name')->label('Tên nhóm / kênh')->required()->maxLength(120)->placeholder('Lễ tân Campe Đà Lạt'),
                BranchPicker::make('branch_id')->label('Chi nhánh')->placeholder('Tất cả chi nhánh')
                    ->options(fn () => Branch::query()->orderBy('name')->pluck('name', 'id')),
                TextInput::make('bot_token')->label('Bot Token')->password()->revealable()->maxLength(100)->columnSpanFull()
                    ->required(fn (string $operation) => $operation === 'create')
                    ->placeholder(fn (?TelegramChannel $record) => $record ? 'Đã lưu ('.$record->maskedToken().') — để trống để giữ nguyên' : '123456789:AA…')
                    ->helperText('Lấy từ @BotFather. Được mã hóa khi lưu và không hiển thị lại.'),
                TextInput::make('chat_id')->label('Chat ID')->required()->maxLength(64)->placeholder('-1001234567890')
                    ->helperText('Thêm bot vào nhóm, gửi một tin nhắn, rồi lấy Chat ID (nhóm thường bắt đầu bằng -100).'),
                Toggle::make('is_enabled')->label('Đang bật')->default(true)->inline(false),
            ]),
            Section::make('Sự kiện nhận thông báo')->columnSpan(1)->schema([
                CheckboxList::make('events')->hiddenLabel()->required()
                    ->options(collect(ActivityEvent::staffEvents())->mapWithKeys(fn (ActivityEvent $e) => [$e->value => $e->getLabel()]))
                    ->default([ActivityEvent::ReservationCreated->value, ActivityEvent::CheckInRequested->value, ActivityEvent::CheckOutRequested->value, ActivityEvent::OrderCreated->value])
                    ->bulkToggleable(),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('Kênh')->weight('medium')
                    ->description(fn (TelegramChannel $record) => ($record->bot_username ? '@'.$record->bot_username.' · ' : '').'Chat ID '.$record->chat_id),
                TextColumn::make('branch.name')->label('Chi nhánh')->placeholder('Tất cả'),
                TextColumn::make('events')->label('Sự kiện')->formatStateUsing(fn ($state, TelegramChannel $record) => count((array) $record->events).' sự kiện'),
                IconColumn::make('is_enabled')->label('Bật')->boolean(),
                TextColumn::make('last_status')->label('Kết nối')->badge()
                    ->formatStateUsing(fn (?string $state) => match ($state) {
                        'ok' => 'Hoạt động', 'error' => 'Lỗi', default => 'Chưa kiểm tra'
                    })
                    ->color(fn (?string $state) => match ($state) {
                        'ok' => 'success', 'error' => 'danger', default => 'gray'
                    })
                    ->description(fn (TelegramChannel $record) => $record->last_error),
            ])
            ->recordActions([
                static::testConnectionAction(),
                static::sendTestAction(),
                EditAction::make()->label('Sửa'),
            ]);
    }

    public static function testConnectionAction(): Action
    {
        return Action::make('test_connection')->label('Kiểm tra kết nối')->icon(Heroicon::OutlinedSignal)->color('gray')
            ->action(function (TelegramChannel $record): void {
                try {
                    $bot = app(TelegramService::class)->testConnection(auth()->user(), $record);
                    Notification::make()->title('Kết nối thành công')->body('Bot '.$bot)->success()->send();
                } catch (DomainException $e) {
                    Notification::make()->title('Kết nối thất bại')->body($e->getMessage())->danger()->send();
                }
            });
    }

    public static function sendTestAction(): Action
    {
        return Action::make('send_test')->label('Gửi thử')->icon(Heroicon::OutlinedPaperAirplane)->color('gray')
            ->requiresConfirmation()->modalDescription('Gửi một tin nhắn thử tới nhóm này.')
            ->action(fn (TelegramChannel $record) => DomainAction::run(
                fn () => app(TelegramService::class)->sendTest(auth()->user(), $record),
                'Đã đưa tin nhắn thử vào hàng đợi — xem kết quả ở Lịch sử Telegram',
            ));
    }

    public static function getPages(): array
    {
        return [
            'index' => ListTelegramChannels::route('/'),
            'create' => CreateTelegramChannel::route('/create'),
            'edit' => EditTelegramChannel::route('/{record}/edit'),
        ];
    }
}
