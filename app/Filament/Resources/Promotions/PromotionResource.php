<?php

declare(strict_types=1);

namespace App\Filament\Resources\Promotions;

use App\Enums\Promotion\DiscountType;
use App\Enums\Promotion\PromotionChannel;
use App\Enums\Promotion\PromotionState;
use App\Enums\Promotion\RedemptionStatus;
use App\Filament\NavigationGroup;
use App\Filament\Resources\Promotions\Pages\CreatePromotion;
use App\Filament\Resources\Promotions\Pages\EditPromotion;
use App\Filament\Resources\Promotions\Pages\ListPromotions;
use App\Filament\Resources\Promotions\RelationManagers\RedemptionsRelationManager;
use App\Filament\Support\DomainAction;
use App\Filament\Support\SentenceCaseLabels;
use App\Models\AccommodationType;
use App\Models\MenuCategory;
use App\Models\Product;
use App\Models\Promotion;
use App\Services\Promotion\PromotionManager;
use App\Support\BranchScope;
use App\Support\Money;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Promotions & discount codes. Branch Admins run their branches' promotions and
 * see platform-wide ones read-only; every write goes through PromotionManager.
 * Usage (used_count, redemptions) is a read-only report.
 */
class PromotionResource extends Resource
{
    use SentenceCaseLabels;

    protected static ?string $model = Promotion::class;

    protected static ?string $modelLabel = 'khuyến mãi';

    protected static ?string $pluralModelLabel = 'khuyến mãi & mã giảm giá';

    protected static ?string $navigationLabel = 'Khuyến mãi & mã giảm giá';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTicket;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Finance;

    protected static ?int $navigationSort = 6;

    protected static ?string $recordTitleAttribute = 'name';

    public static function getEloquentQuery(): Builder
    {
        $user = auth()->user();
        $query = parent::getEloquentQuery();

        return $user === null ? $query->whereRaw('1 = 0') : $query->forUserScope($user);
    }

    public static function form(Schema $schema): Schema
    {
        $user = auth()->user();
        $branchOptions = BranchScope::options($user);

        return $schema->columns(3)->components([
            Section::make('Thông tin')->columnSpan(2)->columns(2)->schema([
                TextInput::make('name')->label('Tên chương trình')->required()->maxLength(120)->columnSpanFull()
                    ->placeholder('Ưu đãi cuối tuần tháng 12'),
                Textarea::make('description')->label('Mô tả ngắn (hiện cho khách)')->rows(2)->maxLength(500)->columnSpanFull(),
                Select::make('branch_id')->label('Phạm vi')
                    ->options($branchOptions)
                    ->placeholder($user?->isSuperAdmin() ? 'Toàn hệ thống' : 'Chọn chi nhánh')
                    ->required(! $user?->isSuperAdmin())
                    ->default(BranchScope::defaultBranchId($user))
                    ->disabled(BranchScope::isSingleBranch($user))->dehydrated()
                    ->live()
                    ->helperText($user?->isSuperAdmin() ? 'Để trống = áp dụng mọi chi nhánh.' : null),
                TextInput::make('code')->label('Mã giảm giá')->maxLength(32)
                    ->placeholder('Để trống = tự áp dụng')
                    ->helperText('Có mã: khách nhập mã ở bước thanh toán. Không có mã: tự áp dụng khi đơn đủ điều kiện.')
                    ->extraInputAttributes(['class' => 'font-mono uppercase']),
                CheckboxList::make('channels')->label('Áp dụng cho')->required()
                    ->options(collect(PromotionChannel::cases())->mapWithKeys(fn (PromotionChannel $c) => [$c->value => $c->getLabel()])->all())
                    ->default([PromotionChannel::Stay->value])->columns(3)->columnSpanFull(),
            ]),
            Section::make('Trạng thái')->columnSpan(1)->schema([
                Toggle::make('is_active')->label('Đang bật')->default(true),
                DateTimePicker::make('starts_at')->label('Bắt đầu')->seconds(false)->timezone(config('campe.display_timezone')),
                DateTimePicker::make('ends_at')->label('Kết thúc')->seconds(false)->timezone(config('campe.display_timezone'))->after('starts_at'),
                Placeholder::make('usage')->label('Đã dùng')->visibleOn('edit')
                    ->content(function (?Promotion $record): string {
                        if ($record === null) {
                            return '—';
                        }
                        $summary = app(PromotionManager::class)->usageSummary($record);

                        return $summary['uses'].($record->usage_limit ? ' / '.$record->usage_limit : '').' lượt · giảm '.$summary['discount']->format();
                    }),
            ]),
            Section::make('Mức giảm')->columnSpan(2)->columns(2)->schema([
                Radio::make('discount_type')->label('Kiểu giảm')->options(DiscountType::class)->default(DiscountType::Percent->value)->required()->live()->inline()->columnSpanFull(),
                TextInput::make('discount_value')->label(fn (Get $get) => self::isPercent($get('discount_type')) ? 'Phần trăm giảm' : 'Số tiền giảm')
                    ->numeric()->required()->minValue(0.01)
                    ->maxValue(fn (Get $get) => self::isPercent($get('discount_type')) ? 100 : 999999999)
                    ->suffix(fn (Get $get) => self::isPercent($get('discount_type')) ? '%' : '₫'),
                TextInput::make('max_discount')->label('Giảm tối đa')->numeric()->minValue(0)->suffix('₫')
                    ->visible(fn (Get $get) => self::isPercent($get('discount_type')))->placeholder('Không giới hạn'),
                TextInput::make('min_subtotal')->label('Giá trị đơn tối thiểu')->numeric()->minValue(0)->suffix('₫')->placeholder('Không yêu cầu'),
                Toggle::make('is_stackable')->label('Cho phép cộng dồn')
                    ->helperText('Chỉ các khuyến mãi cùng bật "cộng dồn" mới cộng với nhau; nếu không, khách nhận ưu đãi lớn nhất.'),
                TextInput::make('priority')->label('Độ ưu tiên')->numeric()->integer()->default(0)->minValue(-100)->maxValue(100)
                    ->helperText('Khi bằng giá trị giảm, khuyến mãi ưu tiên cao hơn được chọn.'),
            ]),
            Section::make('Giới hạn lượt dùng')->columnSpan(1)->schema([
                TextInput::make('usage_limit')->label('Tổng số lượt')->numeric()->integer()->minValue(1)->placeholder('Không giới hạn'),
                TextInput::make('per_customer_limit')->label('Số lượt mỗi khách')->numeric()->integer()->minValue(1)->placeholder('Không giới hạn')
                    ->helperText('Khách được nhận diện theo tài khoản (hoặc số điện thoại tại quầy). Khách vãng lai không dùng được mã có giới hạn này.'),
            ]),
            Section::make('Phạm vi sản phẩm (không bắt buộc)')->columnSpan(2)->columns(1)
                ->description('Để trống = giảm trên toàn bộ đơn. Khi chọn, chỉ phần tiền của hạng phòng / danh mục / món được chọn được giảm.')
                ->schema([
                    Select::make('accommodation_type_ids')->label('Hạng phòng')->multiple()->searchable()
                        ->options(fn (Get $get) => self::stayOptions($get('branch_id'))),
                    Select::make('menu_category_ids')->label('Danh mục đồ uống')->multiple()->searchable()
                        ->options(fn () => MenuCategory::query()->orderBy('sort_order')->pluck('name', 'id')->all()),
                    Select::make('product_ids')->label('Món')->multiple()->searchable()
                        ->options(fn (Get $get) => self::productOptions($get('branch_id'))),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('branch:id,name')
                ->withSum(['redemptions as discount_given' => fn (Builder $q) => $q->where('status', RedemptionStatus::Applied->value)], 'amount')
                ->withSum(['redemptions as sales_with_promo' => fn (Builder $q) => $q->where('status', RedemptionStatus::Applied->value)], 'subtotal'))
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('name')->label('Chương trình')->weight('medium')->searchable()
                    ->description(fn (Promotion $record) => $record->benefitLabel()),
                TextColumn::make('code')->label('Mã')->fontFamily('mono')->searchable()->placeholder('Tự áp dụng')->copyable(),
                TextColumn::make('branch.name')->label('Phạm vi')->placeholder('Toàn hệ thống'),
                TextColumn::make('state')->label('Trạng thái')->badge()
                    ->state(fn (Promotion $record): PromotionState => $record->state()),
                TextColumn::make('used_count')->label('Lượt dùng')->alignEnd()
                    ->formatStateUsing(fn (Promotion $record) => $record->used_count.($record->usage_limit ? ' / '.$record->usage_limit : '')),
                TextColumn::make('discount_given')->label('Tổng tiền giảm')->alignEnd()
                    ->formatStateUsing(fn ($state) => Money::of((string) ($state ?: '0'))->format())->default('0'),
                TextColumn::make('sales_with_promo')->label('Giá trị đơn có KM')->alignEnd()->toggleable(isToggledHiddenByDefault: true)
                    ->formatStateUsing(fn ($state) => Money::of((string) ($state ?: '0'))->format())->default('0'),
                TextColumn::make('ends_at')->label('Kết thúc')->dateTime('d/m/Y H:i', config('campe.display_timezone'))->placeholder('—')->sortable(),
            ])
            ->filters([
                SelectFilter::make('branch_id')->label('Chi nhánh')->options(fn () => BranchScope::options(auth()->user()))
                    ->visible(fn () => ! BranchScope::isSingleBranch(auth()->user())),
                SelectFilter::make('kind')->label('Loại')->options(['code' => 'Có mã', 'auto' => 'Tự áp dụng'])
                    ->query(fn (Builder $query, array $data) => match ($data['value'] ?? null) {
                        'code' => $query->whereNotNull('code'),
                        'auto' => $query->whereNull('code'),
                        default => $query,
                    }),
            ])
            ->recordActions([
                EditAction::make()->visible(fn (Promotion $record) => auth()->user()->can('update', $record)),
                Action::make('toggle')
                    ->label(fn (Promotion $record) => $record->is_active ? 'Tạm dừng' : 'Bật lại')
                    ->icon(fn (Promotion $record) => $record->is_active ? 'heroicon-o-pause' : 'heroicon-o-play')
                    ->color('gray')
                    ->visible(fn (Promotion $record) => auth()->user()->can('update', $record))
                    ->action(fn (Promotion $record) => DomainAction::run(
                        fn () => app(PromotionManager::class)->setActive(auth()->user(), $record, ! $record->is_active),
                        $record->is_active ? 'Đã tạm dừng khuyến mãi' : 'Đã bật lại khuyến mãi',
                    )),
                DeleteAction::make()
                    ->visible(fn (Promotion $record) => auth()->user()->can('delete', $record) && $record->used_count === 0)
                    ->using(fn (Promotion $record): bool => DomainAction::run(fn () => app(PromotionManager::class)->delete(auth()->user(), $record), 'Đã xóa khuyến mãi'))
                    ->successNotification(null),
            ])
            ->emptyStateHeading('Chưa có khuyến mãi')
            ->emptyStateDescription('Tạo mã giảm giá cho khách nhập ở bước thanh toán, hoặc khuyến mãi tự áp dụng khi đơn đủ điều kiện.');
    }

    public static function getRelations(): array
    {
        return [RedemptionsRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPromotions::route('/'),
            'create' => CreatePromotion::route('/create'),
            'edit' => EditPromotion::route('/{record}/edit'),
        ];
    }

    private static function isPercent(mixed $type): bool
    {
        return ($type instanceof DiscountType ? $type : DiscountType::tryFrom((string) $type)) !== DiscountType::Fixed;
    }

    /** @return array<int, string> */
    private static function stayOptions(mixed $branchId): array
    {
        $user = auth()->user();

        return AccommodationType::query()
            ->whereIn('branch_id', filled($branchId) ? [(int) $branchId] : array_keys(BranchScope::options($user)))
            ->with('branch:id,name')->orderBy('name')->get(['id', 'name', 'branch_id'])
            ->mapWithKeys(fn (AccommodationType $t) => [$t->id => $t->name.' — '.$t->branch?->name])->all();
    }

    /** @return array<int, string> */
    private static function productOptions(mixed $branchId): array
    {
        return Product::query()
            ->where(fn (Builder $q) => filled($branchId) ? $q->whereNull('branch_id')->orWhere('branch_id', (int) $branchId) : $q->whereNull('branch_id'))
            ->orderBy('name')->limit(500)->pluck('name', 'id')->all();
    }
}
