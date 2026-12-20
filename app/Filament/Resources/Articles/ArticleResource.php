<?php

declare(strict_types=1);

namespace App\Filament\Resources\Articles;

use App\Enums\Content\ArticleStatus;
use App\Enums\Promotion\PromotionState;
use App\Filament\NavigationGroup;
use App\Filament\Resources\Articles\Pages\CreateArticle;
use App\Filament\Resources\Articles\Pages\EditArticle;
use App\Filament\Resources\Articles\Pages\ListArticles;
use App\Filament\Support\SentenceCaseLabels;
use App\Models\AccommodationType;
use App\Models\Article;
use App\Models\ArticleCategory;
use App\Models\Branch;
use App\Models\Promotion;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Builder;
use Filament\Forms\Components\Builder\Block;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Str;
use UnitEnum;

/**
 * News / journal articles composed from reorderable blocks (Filament Builder,
 * drag to reorder). Writes and status changes go through ArticleService.
 */
class ArticleResource extends Resource
{
    use SentenceCaseLabels;

    protected static ?string $model = Article::class;

    protected static ?string $modelLabel = 'bài viết';

    protected static ?string $pluralModelLabel = 'tin tức & bài viết';

    protected static ?string $navigationLabel = 'Tin tức & bài viết';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedNewspaper;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Platform;

    protected static ?int $navigationSort = 2;

    protected static ?string $recordTitleAttribute = 'title';

    private const RICH_TOOLBAR = ['bold', 'italic', 'underline', 'link', 'h2', 'h3', 'blockquote', 'bulletList', 'orderedList', 'undo', 'redo'];

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Tabs::make('article')->persistTabInQueryString()->tabs([
                Tab::make('Nội dung')->icon(Heroicon::OutlinedDocumentText)->columns(3)->schema([
                    Section::make()->columnSpan(2)->columns(2)->schema([
                        TextInput::make('title')->label('Tiêu đề')->required()->maxLength(160)->columnSpanFull()
                            ->live(onBlur: true)
                            ->afterStateUpdated(function (?string $state, Set $set, Get $get, ?Article $record): void {
                                if ($record === null && blank($get('slug'))) {
                                    $set('slug', Str::slug((string) $state));
                                }
                            }),
                        TextInput::make('slug')->label('Đường dẫn (slug)')->maxLength(160)->prefix('/tin-tuc/')
                            ->helperText('Chỉ chữ thường không dấu, số và "-". Để trống sẽ tạo từ tiêu đề.')->columnSpanFull(),
                        Textarea::make('excerpt')->label('Tóm tắt')->rows(2)->maxLength(300)->columnSpanFull()
                            ->helperText('Hiện ở danh sách bài và làm mô tả SEO khi không nhập riêng.'),
                    ]),
                    Section::make()->columnSpan(1)->schema([
                        Select::make('article_category_id')->label('Chuyên mục')
                            ->options(fn () => ArticleCategory::query()->orderBy('sort_order')->pluck('name', 'id')->all())->searchable(),
                        Select::make('branch_id')->label('Chi nhánh liên quan')
                            ->options(fn () => Branch::query()->orderBy('name')->pluck('name', 'id')->all())->searchable()->placeholder('Không'),
                        TagsInput::make('tags')->label('Tag')->placeholder('Thêm tag')->splitKeys(['Tab', ','])
                            ->helperText('Tối đa 12 tag.'),
                    ]),
                    Section::make('Ảnh bìa')->columnSpanFull()->columns(2)->schema([
                        FileUpload::make('cover_image_path')->hiddenLabel()->image()->disk('public')->directory('articles')->visibility('public')
                            ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])->maxSize(5120)
                            ->imageEditor()->imageEditorAspectRatioOptions(['16:9', '4:3']),
                        TextInput::make('cover_image_alt')->label('Mô tả ảnh (alt)')->maxLength(180),
                    ]),
                ]),
                Tab::make('Bố cục bài viết')->icon(Heroicon::OutlinedSquares2x2)->schema([
                    self::blocks(),
                ]),
                Tab::make('SEO')->icon(Heroicon::OutlinedMagnifyingGlass)->columns(2)->schema([
                    TextInput::make('meta_title')->label('Meta title')->maxLength(70)
                        ->helperText('≤ 60 ký tự là đẹp nhất. Để trống = tiêu đề bài.')->columnSpanFull(),
                    Textarea::make('meta_description')->label('Meta description')->rows(2)->maxLength(170)
                        ->helperText('Khoảng 120–160 ký tự. Để trống = tóm tắt.')->columnSpanFull(),
                    FileUpload::make('og_image_path')->label('Ảnh chia sẻ (OG image)')->image()->disk('public')->directory('articles/og')->visibility('public')
                        ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])->maxSize(5120)
                        ->helperText('1200 × 630 px. Để trống = ảnh bìa.'),
                    Section::make()->schema([
                        TextInput::make('canonical_url')->label('URL canonical')->url()->maxLength(255)
                            ->helperText('Chỉ nhập khi bài này đăng lại nội dung gốc ở nơi khác.'),
                        Toggle::make('noindex')->label('Ẩn khỏi Google (noindex)'),
                    ]),
                ]),
            ])->columnSpanFull(),
        ]);
    }

    public static function blocks(): Builder
    {
        $image = fn (string $name = 'image') => FileUpload::make($name)->label('Ảnh')->image()->disk('public')->directory('articles/blocks')->visibility('public')
            ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])->maxSize(5120)->imageEditor();
        $alt = fn () => TextInput::make('alt')->label('Mô tả ảnh (alt)')->maxLength(180);
        $rich = fn () => RichEditor::make('content')->label('Nội dung')->toolbarButtons(self::RICH_TOOLBAR);
        $branches = fn () => Branch::query()->publiclyVisible()->orderBy('name')->pluck('name', 'id')->all();

        return Builder::make('blocks')->hiddenLabel()
            ->blocks([
                Block::make('hero')->label('Hero (ảnh lớn + tiêu đề)')->icon(Heroicon::OutlinedPhoto)->maxItems(1)->columns(2)->schema([
                    TextInput::make('heading')->label('Tiêu đề lớn')->required()->maxLength(160)->columnSpanFull(),
                    Textarea::make('subheading')->label('Dòng phụ')->rows(2)->maxLength(300)->columnSpanFull(),
                    $image(), $alt(),
                    TextInput::make('cta_label')->label('Chữ trên nút')->maxLength(40),
                    TextInput::make('cta_url')->label('Liên kết nút')->maxLength(255)->placeholder('/diem-den'),
                ]),
                Block::make('rich_text')->label('Đoạn văn')->icon(Heroicon::OutlinedBars3BottomLeft)->schema([$rich()->required()]),
                Block::make('image')->label('Ảnh')->icon(Heroicon::OutlinedPhoto)->columns(2)->schema([
                    $image()->required()->columnSpanFull(), $alt(),
                    TextInput::make('caption')->label('Chú thích')->maxLength(240),
                    Radio::make('width')->label('Độ rộng')->options(['normal' => 'Theo cột chữ', 'wide' => 'Rộng', 'full' => 'Tràn màn hình'])->default('normal')->inline(),
                ]),
                Block::make('gallery')->label('Bộ sưu tập ảnh')->icon(Heroicon::OutlinedRectangleGroup)->schema([
                    TextInput::make('heading')->label('Tiêu đề (không bắt buộc)')->maxLength(120),
                    Repeater::make('items')->label('Ảnh')->columns(3)->minItems(2)->maxItems(24)->reorderable()->collapsible()->schema([
                        $image()->required(), $alt(), TextInput::make('caption')->label('Chú thích')->maxLength(200),
                    ])->addActionLabel('Thêm ảnh'),
                ]),
                Block::make('image_text')->label('Ảnh + chữ (2 cột)')->icon(Heroicon::OutlinedViewColumns)->columns(2)->schema([
                    $image(), $alt(),
                    TextInput::make('heading')->label('Tiêu đề')->maxLength(160)->columnSpanFull(),
                    $rich()->columnSpanFull(),
                    Radio::make('image_position')->label('Vị trí ảnh')->options(['left' => 'Trái', 'right' => 'Phải'])->default('left')->inline(),
                ]),
                Block::make('quote')->label('Trích dẫn')->icon(Heroicon::OutlinedChatBubbleBottomCenterText)->columns(2)->schema([
                    Textarea::make('quote')->label('Trích dẫn')->required()->rows(3)->maxLength(600)->columnSpanFull(),
                    TextInput::make('author')->label('Người nói')->maxLength(80),
                    TextInput::make('role')->label('Vai trò')->maxLength(80),
                ]),
                Block::make('booking_cta')->label('Kêu gọi đặt chỗ')->icon(Heroicon::OutlinedCalendarDays)->columns(2)->schema([
                    TextInput::make('heading')->label('Tiêu đề')->maxLength(120)->placeholder('Sẵn sàng cho chuyến đi?'),
                    TextInput::make('button_label')->label('Chữ trên nút')->maxLength(40)->placeholder('Xem chỗ trống'),
                    Textarea::make('text')->label('Mô tả')->rows(2)->maxLength(300)->columnSpanFull(),
                    Select::make('branch_ids')->label('Chi nhánh (để trống = tất cả điểm đến)')->options($branches)->multiple()->maxItems(1)->columnSpanFull(),
                ]),
                Block::make('branch_cards')->label('Thẻ chi nhánh')->icon(Heroicon::OutlinedBuildingStorefront)->schema([
                    TextInput::make('heading')->label('Tiêu đề')->maxLength(120),
                    Select::make('branch_ids')->label('Chi nhánh')->options($branches)->multiple()->required()->maxItems(6),
                ]),
                Block::make('stay_cards')->label('Thẻ hạng phòng')->icon(Heroicon::OutlinedHome)->schema([
                    TextInput::make('heading')->label('Tiêu đề')->maxLength(120),
                    Select::make('accommodation_type_ids')->label('Hạng phòng')->multiple()->required()->maxItems(6)->searchable()
                        ->options(fn () => AccommodationType::query()->active()->with('branch:id,name')->orderBy('name')->get(['id', 'name', 'branch_id'])
                            ->mapWithKeys(fn (AccommodationType $t) => [$t->id => $t->name.' — '.$t->branch?->name])->all()),
                ]),
                Block::make('faq')->label('Câu hỏi thường gặp (FAQ)')->icon(Heroicon::OutlinedQuestionMarkCircle)->schema([
                    TextInput::make('heading')->label('Tiêu đề')->maxLength(120)->placeholder('Câu hỏi thường gặp'),
                    Repeater::make('items')->label('Câu hỏi')->minItems(1)->maxItems(30)->reorderable()->collapsible()
                        ->itemLabel(fn (array $state): ?string => $state['question'] ?? null)
                        ->schema([
                            TextInput::make('question')->label('Câu hỏi')->required()->maxLength(200),
                            Textarea::make('answer')->label('Trả lời')->required()->rows(3)->maxLength(1500),
                        ])->addActionLabel('Thêm câu hỏi'),
                ]),
                Block::make('video')->label('Video')->icon(Heroicon::OutlinedPlayCircle)->columns(2)->schema([
                    TextInput::make('url')->label('Liên kết YouTube / Vimeo')->required()->url()->maxLength(255)->columnSpanFull(),
                    TextInput::make('title')->label('Tiêu đề video')->maxLength(120),
                    TextInput::make('caption')->label('Chú thích')->maxLength(240),
                ]),
                Block::make('pricing')->label('Bảng giá / khuyến mãi')->icon(Heroicon::OutlinedTag)->schema([
                    TextInput::make('heading')->label('Tiêu đề')->maxLength(120)->placeholder('Bảng giá tham khảo'),
                    Textarea::make('intro')->label('Mô tả')->rows(2)->maxLength(300),
                    Repeater::make('rows')->label('Dòng giá')->columns(3)->maxItems(30)->reorderable()->schema([
                        TextInput::make('label')->label('Hạng mục')->required()->maxLength(120),
                        TextInput::make('price')->label('Giá')->maxLength(60)->placeholder('từ 1.200.000 ₫/đêm'),
                        TextInput::make('note')->label('Ghi chú')->maxLength(160),
                    ])->addActionLabel('Thêm dòng'),
                    Select::make('promotion_ids')->label('Khuyến mãi đang chạy')->multiple()->maxItems(6)
                        ->helperText('Chỉ hiển thị khi khuyến mãi còn hiệu lực; tự ẩn khi hết hạn hoặc hết lượt.')
                        ->options(fn () => Promotion::query()->where('is_active', true)->orderByDesc('id')->limit(200)->get()
                            ->filter(fn (Promotion $p) => in_array($p->state(), [PromotionState::Running, PromotionState::Scheduled], true))
                            ->mapWithKeys(fn (Promotion $p) => [$p->id => $p->name.($p->code ? ' ('.$p->code.')' : '')])->all()),
                ]),
            ])
            ->reorderable()->reorderableWithButtons()->collapsible()->cloneable()->blockNumbers(false)
            ->blockPickerColumns(3)->addActionLabel('Thêm khối')->addBetweenActionLabel('Chèn khối')
            ->maxItems(80);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('category:id,name'))
            ->defaultSort('updated_at', 'desc')
            ->columns([
                ImageColumn::make('cover_image_path')->label('')->disk('public')->imageWidth(96)->imageHeight(54),
                TextColumn::make('title')->label('Tiêu đề')->weight('medium')->searchable()->wrap()
                    ->description(fn (Article $record) => '/tin-tuc/'.$record->slug),
                TextColumn::make('category.name')->label('Chuyên mục')->placeholder('—'),
                TextColumn::make('status')->label('Trạng thái')->badge()
                    ->formatStateUsing(fn (Article $record) => $record->status === ArticleStatus::Scheduled && $record->isLive() ? 'Đã xuất bản' : $record->status->getLabel()),
                TextColumn::make('published_at')->label('Ngày đăng')->dateTime('d/m/Y H:i', config('campe.display_timezone'))->placeholder('—')->sortable(),
                TextColumn::make('reading_minutes')->label('Đọc')->suffix(' phút')->alignEnd(),
            ])
            ->filters([
                SelectFilter::make('status')->label('Trạng thái')->options(ArticleStatus::class),
                SelectFilter::make('article_category_id')->label('Chuyên mục')->relationship('category', 'name'),
            ])
            ->recordActions([
                EditAction::make(),
                Action::make('view')->label('Xem')->icon('heroicon-o-arrow-top-right-on-square')->color('gray')
                    ->url(fn (Article $record) => route('articles.show', $record), shouldOpenInNewTab: true),
            ])
            ->emptyStateHeading('Chưa có bài viết')
            ->emptyStateDescription('Soạn bài bằng các khối nội dung (đoạn văn, ảnh, FAQ, kêu gọi đặt chỗ…) rồi kéo thả để sắp xếp.');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListArticles::route('/'),
            'create' => CreateArticle::route('/create'),
            'edit' => EditArticle::route('/{record}/edit'),
        ];
    }
}
