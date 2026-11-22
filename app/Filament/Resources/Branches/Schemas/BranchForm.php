<?php

declare(strict_types=1);

namespace App\Filament\Resources\Branches\Schemas;

use App\Enums\Branch\BranchType;
use App\Enums\User\Permission;
use App\Models\Branch;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

/**
 * Super Admins edit everything. Branch Admins see identity/location fields
 * read-only (disabled fields are not submitted, and BranchService whitelists too).
 */
class BranchForm
{
    public static function configure(Schema $schema): Schema
    {
        $isGlobal = fn (): bool => (bool) auth()->user()?->hasPermission(Permission::BranchesManage);

        return $schema->columns(3)->components([
            Section::make('Thông tin')
                ->columnSpan(2)
                ->columns(2)
                ->schema([
                    TextInput::make('name')->required()->maxLength(120)->disabled(fn () => ! $isGlobal()),
                    TextInput::make('slug')->helperText('Dùng trong đường dẫn công khai. Để trống để tự tạo.')->maxLength(140)
                        ->alphaDash()->disabled(fn () => ! $isGlobal()),
                    Select::make('province_id')->relationship('province', 'name')->searchable()->preload()->required()
                        ->disabled(fn () => ! $isGlobal()),
                    Select::make('type')->options(BranchType::class)->required()->disabled(fn () => ! $isGlobal()),
                    TextInput::make('tagline')->maxLength(180)->columnSpanFull(),
                    Textarea::make('description')->rows(5)->maxLength(5000)->columnSpanFull(),
                ]),
            Section::make('Ảnh bìa')
                ->columnSpan(1)
                ->schema([
                    FileUpload::make('cover_image_path')->hiddenLabel()
                        ->image()->disk('public')->directory('branches/covers')->visibility('public')
                        ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])->maxSize(5120)
                        ->imageEditor(),
                ]),
            Section::make('Vị trí')
                ->columnSpan(2)
                ->columns(2)
                ->schema([
                    TextInput::make('address')->required()->maxLength(255)->columnSpanFull()->disabled(fn () => ! $isGlobal()),
                    TextInput::make('ward')->label('Phường / xã')->maxLength(120)->disabled(fn () => ! $isGlobal()),
                    TextInput::make('timezone')->default('Asia/Ho_Chi_Minh')->required()->rules(['timezone'])->disabled(fn () => ! $isGlobal()),
                    TextInput::make('latitude')->numeric()->minValue(-90)->maxValue(90)->disabled(fn () => ! $isGlobal()),
                    TextInput::make('longitude')->numeric()->minValue(-180)->maxValue(180)->disabled(fn () => ! $isGlobal()),
                    TextInput::make('google_maps_url')->label('Liên kết Google Maps')->url()->maxLength(255)
                        ->regex(Branch::GOOGLE_MAPS_URL_PATTERN)->columnSpanFull()->disabled(fn () => ! $isGlobal()),
                ]),
            Section::make('Liên hệ')
                ->columnSpan(1)
                ->schema([
                    TextInput::make('phone')->tel()->maxLength(20),
                    TextInput::make('email')->email()->maxLength(255),
                ]),
            Section::make('Lưu trú & chính sách')
                ->columnSpan(2)
                ->columns(3)
                ->schema([
                    TimePicker::make('check_in_time')->seconds(false)->required()->default('14:00'),
                    TimePicker::make('check_out_time')->seconds(false)->required()->default('12:00'),
                    TextInput::make('free_cancellation_hours')->numeric()->integer()->minValue(0)->maxValue(720)->default(48)->suffix('giờ'),
                    Textarea::make('reservation_policy')->rows(4)->maxLength(5000)->columnSpanFull(),
                    Textarea::make('cancellation_policy')->rows(3)->maxLength(5000)->columnSpanFull(),
                ]),
            Section::make('Dịch vụ')
                ->columnSpan(1)
                ->schema([
                    Toggle::make('accepts_reservations')->default(true),
                    Toggle::make('accepts_orders')->label('Nhận đặt đồ uống trực tuyến')->default(true),
                    Toggle::make('offers_site_delivery')->label('Giao đồ uống tới lều/nhà gỗ'),
                    Toggle::make('is_featured')->label('Nổi bật trên trang chủ')->visible($isGlobal),
                    TextInput::make('sort_order')->numeric()->integer()->default(0)->visible($isGlobal),
                ]),
            Section::make('SEO chi nhánh')->columnSpanFull()->columns(2)->schema([
                TextInput::make('seo_title')->label('Tiêu đề tìm kiếm')->maxLength(70),
                Textarea::make('seo_description')->label('Mô tả tìm kiếm')->rows(2)->maxLength(170),
                FileUpload::make('seo_image_path')->label('Ảnh chia sẻ')->disk('public')->directory('branches/seo')->visibility('public')
                    ->image()->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])->maxSize(4096)->preventFilePathTampering(),
                Toggle::make('seo_noindex')->label('Ẩn chi nhánh khỏi chỉ mục tìm kiếm')->visible($isGlobal)
                    ->helperText('Áp dụng cho trang chi nhánh, chỗ nghỉ, thực đơn và trải nghiệm.'),
            ]),
        ]);
    }
}
