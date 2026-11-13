<?php

declare(strict_types=1);

namespace App\Filament\Resources\HeroBanners;

use App\Filament\NavigationGroup;
use App\Filament\Resources\HeroBanners\Pages\CreateHeroBanner;
use App\Filament\Resources\HeroBanners\Pages\EditHeroBanner;
use App\Filament\Resources\HeroBanners\Pages\ListHeroBanners;
use App\Filament\Support\DomainAction;
use App\Filament\Support\SentenceCaseLabels;
use App\Models\HeroBanner;
use App\Services\Content\HeroBannerService;
use BackedEnum;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

/** Homepage hero slides (Super Admin). Writes go through HeroBannerService. */
class HeroBannerResource extends Resource
{
    use SentenceCaseLabels;

    protected static ?string $pluralModelLabel = 'banner trang chủ';

    protected static ?string $model = HeroBanner::class;

    protected static ?string $modelLabel = 'banner';

    protected static ?string $navigationLabel = 'Banner trang chủ';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPhoto;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Platform;

    protected static ?int $navigationSort = 1;

    protected static ?string $recordTitleAttribute = 'title';

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(3)->components([
            Section::make('Hình ảnh')->columnSpan(2)->schema([
                FileUpload::make('image_path')->hiddenLabel()->required()
                    ->image()->disk('public')->directory('banners')->visibility('public')
                    ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])->maxSize(6144)
                    ->imageEditor()->imageEditorAspectRatioOptions(['21:9', '16:9'])
                    ->helperText('Ảnh ngang, tối thiểu 2400 × 1000 px. Trên điện thoại, thanh tìm kiếm che phần dưới ảnh.'),
                TextInput::make('image_alt')->label('Mô tả ảnh (alt)')->required()->maxLength(180)
                    ->helperText('Mô tả ảnh cho trình đọc màn hình, VD: "Lều glamping giữa rừng thông lúc bình minh".'),
            ]),
            Section::make('Xuất bản')->columnSpan(1)->schema([
                Toggle::make('is_active')->label('Hiển thị trên trang chủ')->default(true),
                DateTimePicker::make('starts_at')->label('Hiển thị từ')->seconds(false)->timezone(config('campe.display_timezone')),
                DateTimePicker::make('ends_at')->label('Hiển thị đến')->seconds(false)->timezone(config('campe.display_timezone'))->after('starts_at'),
            ]),
            Section::make('Nội dung')->columnSpan(2)->columns(2)->schema([
                TextInput::make('eyebrow')->label('Nhãn nhỏ')->maxLength(60)->placeholder('Ưu đãi mùa thu'),
                TextInput::make('title')->required()->maxLength(120)->placeholder('Thức dậy giữa rừng thông')->columnSpanFull(),
                TextInput::make('subtitle')->maxLength(255)->columnSpanFull(),
                TextInput::make('cta_label')->label('Chữ trên nút')->maxLength(40)->placeholder('Xem chỗ ở')->requiredWith('cta_url'),
                TextInput::make('cta_url')->label('Liên kết nút')->maxLength(255)->placeholder('/destinations/lam-dong')
                    ->requiredWith('cta_label')
                    ->rule(fn () => function (string $attribute, mixed $value, Closure $fail): void {
                        if (! HeroBannerService::isSafeLink(is_string($value) ? trim($value) : null)) {
                            $fail('Dùng đường dẫn bắt đầu bằng "/" hoặc địa chỉ https:// đầy đủ.');
                        }
                    }),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->reorderable('sort_order')
            ->defaultSort('sort_order')
            ->columns([
                ImageColumn::make('image_path')->label('')->disk('public')->imageWidth(120)->imageHeight(52),
                TextColumn::make('title')->weight('medium')->searchable()->description(fn (HeroBanner $record) => $record->subtitle),
                TextColumn::make('visibility')->label('Trạng thái')->badge()
                    ->state(fn (HeroBanner $record) => match (true) {
                        ! $record->is_active => 'Đang ẩn',
                        $record->starts_at?->isFuture() => 'Đã lên lịch',
                        $record->ends_at !== null && $record->ends_at->isPast() => 'Đã kết thúc',
                        default => 'Đang hiển thị',
                    })
                    ->color(fn (string $state) => match ($state) {
                        'Đang hiển thị' => 'success',
                        'Đã lên lịch' => 'info',
                        default => 'gray',
                    }),
                TextColumn::make('starts_at')->label('Từ')->dateTime('d M Y H:i', config('campe.display_timezone'))->placeholder('—'),
                TextColumn::make('ends_at')->label('Đến')->dateTime('d M Y H:i', config('campe.display_timezone'))->placeholder('—'),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()->using(function (HeroBanner $record): bool {
                    return DomainAction::run(fn () => app(HeroBannerService::class)->delete(auth()->user(), $record), 'Đã xóa banner');
                })->successNotification(null),
            ])
            ->headerActions([
                Action::make('preview')->label('Xem trang chủ')->icon('heroicon-o-arrow-top-right-on-square')->color('gray')
                    ->url(fn () => route('home'), shouldOpenInNewTab: true),
            ])
            ->emptyStateHeading('Chưa có banner')
            ->emptyStateDescription('Khi chưa có banner, trang chủ hiển thị tranh phong cảnh của Campe. Tối đa '.HeroBannerService::MAX_LIVE.' banner đang hiển thị được xoay vòng theo thứ tự.');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListHeroBanners::route('/'),
            'create' => CreateHeroBanner::route('/create'),
            'edit' => EditHeroBanner::route('/{record}/edit'),
        ];
    }
}
