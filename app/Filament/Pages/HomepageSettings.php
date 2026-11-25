<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Data\HomepageConfig;
use App\Enums\Content\HomepageLayout;
use App\Enums\Content\HomepageMode;
use App\Enums\User\Permission;
use App\Filament\NavigationGroup;
use App\Filament\Support\BranchPicker;
use App\Filament\Support\DomainAction;
use App\Models\AccommodationType;
use App\Models\Branch;
use App\Services\Content\HomepageService;
use App\Services\Content\HomepageSettingsService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Html;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\HtmlString;
use UnitEnum;

/** Homepage mode (Auto / Single / Multi), featured branch, hero, sections and SEO. Super Admins only. */
class HomepageSettings extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedHome;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Platform;

    protected static ?string $navigationLabel = 'Cấu hình trang chủ';

    protected static ?string $title = 'Cấu hình trang chủ';

    protected static ?int $navigationSort = 5;

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->hasPermission(Permission::SettingsManage);
    }

    public function mount(): void
    {
        $this->fillForm();
    }

    private function fillForm(): void
    {
        $c = app(HomepageSettingsService::class)->current();

        $this->form->fill([
            'mode' => $c->mode->value,
            'featured_branch_id' => $c->featuredBranchId,
            'hero_title' => $c->heroTitle,
            'hero_subtitle' => $c->heroSubtitle,
            'hero_image_path' => $c->heroImagePath,
            'cta_label' => $c->ctaLabel,
            'cta_url' => $c->ctaUrl,
            'featured_accommodation_type_ids' => $c->featuredTypeIds,
            'featured_amenity_ids' => $c->featuredAmenityIds,
            'single_sections' => array_values(array_filter(array_keys(HomepageConfig::SINGLE_SECTIONS), fn ($k) => $c->shows($k))),
            'multi_sections' => array_values(array_filter(array_keys(HomepageConfig::MULTI_SECTIONS), fn ($k) => $c->shows($k))),
            'seo_title' => $c->seoTitle,
            'seo_description' => $c->seoDescription,
            'seo_image_path' => $c->seoImagePath,
            'site_description' => $c->siteDescription,
            'site_image_path' => $c->siteImagePath,
            'google_verification' => $c->googleVerification,
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->columns(3)->components([
            Section::make('Chế độ hiển thị')->columnSpan(2)->schema([
                Html::make(fn (): HtmlString => $this->statusHtml()),
                Radio::make('mode')->hiddenLabel()->required()->options(HomepageMode::class)->live(),
                BranchPicker::make('featured_branch_id')->label('Cơ sở nổi bật')->native(false)->searchable()->live()
                    ->options(fn () => Branch::query()->publiclyVisible()->orderBy('name')->pluck('name', 'id'))
                    ->required(fn (Get $get): bool => in_array($get('mode'), [HomepageMode::Single, HomepageMode::Single->value], true))
                    ->helperText('Dùng cho chế độ "Một cơ sở". Ở chế độ Tự động, cơ sở duy nhất đang công khai được chọn tự động.'),
            ]),

            Section::make('SEO trang chủ')->columnSpan(1)->schema([
                TextInput::make('seo_title')->label('Tiêu đề SEO')->maxLength(70)
                    ->helperText('Để trống: "Campe — tên cơ sở" (một cơ sở) hoặc tiêu đề mặc định.'),
                Textarea::make('seo_description')->label('Mô tả SEO')->maxLength(170)->rows(3),
                FileUpload::make('seo_image_path')->label('Ảnh chia sẻ (Open Graph)')
                    ->image()->disk('public')->directory('homepage')->visibility('public')
                    ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])->maxSize(4096)
                    ->helperText('1200 × 630 px. Để trống: dùng ảnh hero.'),
            ]),

            Section::make('SEO toàn trang')->columnSpanFull()->columns(3)->schema([
                Textarea::make('site_description')->label('Mô tả dự phòng')->maxLength(170)->rows(3),
                FileUpload::make('site_image_path')->label('Ảnh chia sẻ dự phòng')->image()->disk('public')
                    ->directory('homepage/site-seo')->visibility('public')->maxSize(4096)
                    ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])->preventFilePathTampering(),
                TextInput::make('google_verification')->label('Mã xác minh Google')->maxLength(255)->alphaDash()
                    ->helperText('Nhập riêng giá trị content của thẻ google-site-verification.'),
            ]),

            Section::make('Hero')->columnSpan(2)->columns(2)->schema([
                TextInput::make('hero_title')->label('Tiêu đề')->maxLength(120)
                    ->helperText('Để trống: tên cơ sở (một cơ sở) hoặc tiêu đề mặc định của Campe.'),
                TextInput::make('hero_subtitle')->label('Phụ đề')->maxLength(255),
                TextInput::make('cta_label')->label('Chữ trên nút phụ')->maxLength(40)->placeholder('VD: Khám phá không gian'),
                TextInput::make('cta_url')->label('Liên kết nút phụ')->maxLength(255)->placeholder('/co-so/… hoặc https://…')
                    ->regex('#^(/(?!/)|https://)#')->validationMessages(['regex' => 'Liên kết phải bắt đầu bằng "/" hoặc "https://".']),
                FileUpload::make('hero_image_path')->label('Ảnh hero')->columnSpanFull()
                    ->image()->disk('public')->directory('homepage')->visibility('public')
                    ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])->maxSize(6144)
                    ->helperText('Ảnh thật của cơ sở, ngang, tối thiểu 2400 × 1200 px. Để trống: ảnh bìa của cơ sở. Chế độ nhiều cơ sở vẫn ưu tiên Banner trang chủ.'),
            ]),

            Section::make('Hiển thị các khối')->columnSpan(1)->schema([
                CheckboxList::make('single_sections')->label('Trang một cơ sở')->options(HomepageConfig::SINGLE_SECTIONS),
                CheckboxList::make('multi_sections')->label('Trang nhiều cơ sở')->options(HomepageConfig::MULTI_SECTIONS),
            ]),

            Section::make('Nổi bật (trang một cơ sở)')->columnSpanFull()->columns(2)
                ->description('Để trống để hiển thị tất cả chỗ ở / tiện ích đang hoạt động của cơ sở.')
                ->schema([
                    CheckboxList::make('featured_accommodation_type_ids')->label('Chỗ ở nổi bật')->columns(2)
                        ->options(fn (Get $get) => $get('featured_branch_id')
                            ? AccommodationType::query()->where('branch_id', $get('featured_branch_id'))->active()->orderBy('sort_order')->pluck('name', 'id')
                            : [])
                        ->hint(fn (Get $get) => $get('featured_branch_id') ? null : 'Chọn cơ sở nổi bật trước'),
                    CheckboxList::make('featured_amenity_ids')->label('Dịch vụ / tiện ích nổi bật')->columns(2)
                        ->options(fn (Get $get) => $get('featured_branch_id')
                            ? Branch::query()->find($get('featured_branch_id'))?->amenities()->pluck('amenities.name', 'amenities.id') ?? []
                            : []),
                ]),
        ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->id('homepage-settings-form')
                ->livewireSubmitHandler('save')
                ->footer([
                    Actions::make([
                        Action::make('save')->label('Lưu cấu hình')->submit('save')->keyBindings(['mod+s']),
                        Action::make('view')->label('Xem trang chủ')->color('gray')->url(route('home'), shouldOpenInNewTab: true),
                    ]),
                ]),
        ]);
    }

    public function save(): void
    {
        $data = $this->form->getState();
        $single = (array) ($data['single_sections'] ?? []);
        $multi = (array) ($data['multi_sections'] ?? []);

        $sections = [];
        foreach (array_keys(HomepageConfig::SINGLE_SECTIONS) as $key) {
            $sections[$key] = in_array($key, $single, true);
        }
        foreach (array_keys(HomepageConfig::MULTI_SECTIONS) as $key) {
            // "coffee" and "reviews" exist in both layouts: on if ticked in either list.
            $sections[$key] = ($sections[$key] ?? false) || in_array($key, $multi, true);
        }

        $saved = DomainAction::run(fn () => app(HomepageSettingsService::class)->update(auth()->user(), [
            'mode' => ($data['mode'] ?? null) instanceof HomepageMode ? $data['mode']->value : ($data['mode'] ?? null),
            'featured_branch_id' => $data['featured_branch_id'] ?? null,
            'hero_title' => $data['hero_title'] ?? null,
            'hero_subtitle' => $data['hero_subtitle'] ?? null,
            'hero_image_path' => $data['hero_image_path'] ?? null,
            'cta_label' => $data['cta_label'] ?? null,
            'cta_url' => $data['cta_url'] ?? null,
            'featured_accommodation_type_ids' => $data['featured_accommodation_type_ids'] ?? [],
            'featured_amenity_ids' => $data['featured_amenity_ids'] ?? [],
            'sections' => $sections,
            'seo_title' => $data['seo_title'] ?? null,
            'seo_description' => $data['seo_description'] ?? null,
            'seo_image_path' => $data['seo_image_path'] ?? null,
            'site_description' => $data['site_description'] ?? null,
            'site_image_path' => $data['site_image_path'] ?? null,
            'google_verification' => $data['google_verification'] ?? null,
        ]), 'Đã lưu cấu hình trang chủ');

        if ($saved) {
            $this->fillForm();
        }
    }

    private function statusHtml(): HtmlString
    {
        $resolved = app(HomepageService::class)->resolve();
        $label = match ($resolved->layout) {
            HomepageLayout::Single => 'Trang một cơ sở — '.e((string) $resolved->branch?->name),
            HomepageLayout::Multi => 'Trang danh sách nhiều cơ sở',
            HomepageLayout::Empty => 'Trang trống (chưa có cơ sở nào hiển thị công khai)',
        };
        $warning = $resolved->fellBack
            ? '<p style="margin-top:.35rem;color:rgb(180 83 9)">Cơ sở nổi bật không còn hiển thị công khai — trang chủ đang tự chuyển như chế độ Tự động.</p>'
            : '';

        return new HtmlString('<p class="campe-muted">Trang chủ hiện đang hiển thị: <strong>'.$label.'</strong>'
            .' ('.count(app(HomepageService::class)->visibleBranchIds()).' cơ sở công khai).</p>'.$warning);
    }
}
