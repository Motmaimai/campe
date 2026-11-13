<?php

declare(strict_types=1);

namespace App\Filament\Resources\EmailTemplates;

use App\Enums\Email\EmailGroup;
use App\Enums\Notification\ActivityEvent;
use App\Filament\NavigationGroup;
use App\Filament\Resources\EmailTemplates\Pages\CreateEmailTemplate;
use App\Filament\Resources\EmailTemplates\Pages\EditEmailTemplate;
use App\Filament\Resources\EmailTemplates\Pages\ListEmailTemplates;
use App\Filament\Support\DomainAction;
use App\Filament\Support\SentenceCaseLabels;
use App\Models\EmailTemplate;
use App\Services\Notification\EmailRenderer;
use App\Services\Notification\EmailService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Html;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\HtmlString;
use UnitEnum;

/** Editable customer email templates (Super Admin). Writes go through EmailTemplateService. */
class EmailTemplateResource extends Resource
{
    use SentenceCaseLabels;

    protected static ?string $model = EmailTemplate::class;

    protected static ?string $modelLabel = 'mẫu email';

    protected static ?string $pluralModelLabel = 'mẫu email';

    protected static ?string $navigationLabel = 'Mẫu email';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedEnvelope;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Communication;

    protected static ?int $navigationSort = 1;

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(3)->components([
            Section::make('Nội dung')->columnSpan(2)->schema([
                Select::make('key')->label('Sự kiện gửi')
                    ->options(fn () => collect(ActivityEvent::cases())
                        ->reject(fn (ActivityEvent $e) => EmailTemplate::query()->where('key', $e->value)->exists())
                        ->mapWithKeys(fn (ActivityEvent $e) => [$e->value => $e->getLabel().' ('.$e->value.')']))
                    ->required()->searchable()
                    ->visibleOn('create'),
                Select::make('group')->label('Nhóm')->options(EmailGroup::class)->required()->visibleOn('create'),
                TextInput::make('name')->label('Tên mẫu')->required()->maxLength(120),
                TextInput::make('subject')->label('Tiêu đề email')->required()->maxLength(200)
                    ->helperText('Có thể dùng biến, ví dụ: Đặt chỗ {{reservation_code}} đã được xác nhận'),
                Textarea::make('html')->label('Nội dung HTML')->required()->rows(16)->extraInputAttributes(['style' => 'font-family:monospace;font-size:13px'])
                    ->helperText('HTML đơn giản (p, strong, a, ul, table…). Mã script và thuộc tính sự kiện bị loại bỏ khi lưu. Liên kết có class="button" hiển thị thành nút.'),
                Textarea::make('text')->label('Nội dung dạng văn bản (không bắt buộc)')->rows(6)
                    ->helperText('Để trống để tự tạo từ nội dung HTML.'),
            ]),
            Section::make('Cài đặt')->columnSpan(1)->schema([
                Toggle::make('is_enabled')->label('Bật gửi email này')->default(true),
                Html::make(new HtmlString(
                    '<div class="campe-muted" style="line-height:1.7"><strong>Biến dữ liệu</strong><br>'
                    .collect(EmailRenderer::VARIABLES)->map(fn ($v) => '<code>{{'.$v.'}}</code>')->join(' ')
                    .'<br><br><strong>Khối tóm tắt (do hệ thống tạo)</strong><br>'
                    .collect(EmailRenderer::BLOCKS)->map(fn ($v) => '<code>{{'.$v.'}}</code>')->join(' ')
                    .'<br><br>Biến không có dữ liệu sẽ để trống. Không thể chèn mã PHP/Blade.</div>'
                )),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('group')
            ->columns([
                TextColumn::make('name')->label('Mẫu')->weight('medium')->searchable()
                    ->description(fn (EmailTemplate $record) => $record->key),
                TextColumn::make('group')->label('Nhóm')->badge(),
                TextColumn::make('subject')->label('Tiêu đề')->limit(60)->toggleable(),
                IconColumn::make('is_enabled')->label('Đang bật')->boolean(),
                TextColumn::make('updated_at')->label('Cập nhật')->since()->toggleable(),
            ])
            ->filters([
                SelectFilter::make('group')->label('Nhóm')->options(EmailGroup::class),
            ])
            ->recordActions([
                static::previewAction(),
                static::sendTestAction(),
                EditAction::make()->label('Sửa'),
            ]);
    }

    public static function previewAction(): Action
    {
        return Action::make('preview')->label('Xem trước')->icon(Heroicon::OutlinedEye)->color('gray')
            ->modalHeading(fn (EmailTemplate $record) => 'Xem trước: '.$record->name)
            ->modalWidth('3xl')->modalSubmitAction(false)->modalCancelActionLabel('Đóng')
            ->modalContent(function (EmailTemplate $record): HtmlString {
                $rendered = app(EmailService::class)->preview($record);

                return new HtmlString(
                    '<p style="margin-bottom:.5rem"><strong>Tiêu đề:</strong> '.e($rendered['subject']).'</p>'
                    .'<iframe sandbox="" style="width:100%;height:560px;border:1px solid #e5e7eb;border-radius:.5rem;background:#fff" srcdoc="'.e($rendered['html']).'"></iframe>'
                    .'<p class="campe-muted" style="margin-top:.5rem">Dữ liệu mẫu, không phải khách thật.</p>'
                );
            });
    }

    public static function sendTestAction(): Action
    {
        return Action::make('send_test')->label('Gửi thử')->icon(Heroicon::OutlinedPaperAirplane)->color('gray')
            ->schema([TextInput::make('email')->label('Gửi tới')->email()->required()->default(fn () => auth()->user()->email)])
            ->modalHeading('Gửi thử email')->modalSubmitActionLabel('Gửi')
            ->action(fn (EmailTemplate $record, array $data) => DomainAction::run(
                fn () => app(EmailService::class)->sendTest(auth()->user(), $record, $data['email']),
                'Đã đưa email thử vào hàng đợi gửi',
            ));
    }

    public static function getPages(): array
    {
        return [
            'index' => ListEmailTemplates::route('/'),
            'create' => CreateEmailTemplate::route('/create'),
            'edit' => EditEmailTemplate::route('/{record}/edit'),
        ];
    }
}
