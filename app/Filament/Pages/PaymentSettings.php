<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Enums\User\Permission;
use App\Filament\NavigationGroup;
use App\Filament\Support\BranchPicker;
use App\Filament\Support\DomainAction;
use App\Models\Branch;
use App\Services\Payment\PaymentSettingsService;
use App\Support\VietQr;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Pages\Concerns\HasUnsavedDataChangesAlert;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Html;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use InvalidArgumentException;
use UnitEnum;

/**
 * VietQR receiving account and SePay auto-confirmation, stored in the
 * database (encrypted) instead of .env. Super Admins only.
 */
class PaymentSettings extends Page
{
    use HasUnsavedDataChangesAlert;

    protected function hasUnsavedDataChangesAlert(): bool
    {
        return true;
    }

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedQrCode;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Finance;

    protected static ?string $navigationLabel = 'Cấu hình thanh toán';

    protected static ?string $title = 'Cấu hình thanh toán';

    protected static ?int $navigationSort = 20;

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public bool $hasToken = false;

    /** 'default' = default account; otherwise a branch id with its own receiving account. */
    public string $scope = 'default';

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
        $current = app(PaymentSettingsService::class)->vietQr($this->scope === 'default' ? null : (int) $this->scope);
        $this->hasToken = $current['has_token'];

        $this->form->fill([
            'scope' => $this->scope,
            'transfer_prefix' => $current['transfer_prefix'],
            'enabled' => $current['enabled'],
            'bank_bin' => $current['bank_bin'] ?: null,
            'account_number' => $current['account_number'],
            'account_name' => $current['account_name'],
            'sepay_webhook_token' => null,
            'clear_token' => false,
        ]);
        $this->rememberData();
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->columns(3)->components([
            Section::make('Phạm vi áp dụng')->columnSpanFull()->schema([
                BranchPicker::make('scope')->label('Cấu hình cho')->live()->viewData(['guardScope' => true])
                    ->options(fn () => ['default' => 'Tài khoản mặc định (mọi chi nhánh)'] + Branch::query()->orderBy('name')->pluck('name', 'id')->mapWithKeys(fn ($n, $id) => [(string) $id => 'Chi nhánh: '.$n])->all())
                    ->afterStateUpdated(function (?string $state): void {
                        $this->scope = (string) ($state ?: 'default');
                        $this->fillForm();
                    })
                    ->helperText(fn () => ($own = app(PaymentSettingsService::class)->branchesWithOwnAccount()) === []
                        ? 'Chưa có chi nhánh nào dùng tài khoản riêng.'
                        : 'Chi nhánh có tài khoản riêng: '.implode(', ', $own).'. Bật/tắt VietQR và khóa SePay là cấu hình chung.'),
            ]),
            Section::make('Tài khoản nhận VietQR')
                ->description('Khách quét mã VietQR (NAPAS); số tiền và nội dung chuyển khoản được điền sẵn trong ứng dụng ngân hàng.')
                ->columnSpan(2)->columns(2)
                ->schema([
                    Toggle::make('enabled')->columnSpanFull()
                        ->label(fn () => $this->scope === 'default' ? 'Cho phép khách thanh toán VietQR' : 'Dùng tài khoản riêng cho chi nhánh này')
                        ->helperText(fn () => $this->scope === 'default' ? 'Hiển thị ở bước thanh toán đặt chỗ và gọi đồ uống.' : 'Khi tắt, chi nhánh dùng tài khoản mặc định.'),
                    Select::make('bank_bin')->label('Ngân hàng')->required()->searchable()
                        ->options(PaymentSettingsService::bankOptions())->live(),
                    TextInput::make('account_number')->label('Số tài khoản')->required()->maxLength(19)
                        ->regex('/^\s*[A-Za-z0-9 ]{1,23}\s*$/')->live(onBlur: true),
                    TextInput::make('transfer_prefix')->label('Tiền tố nội dung chuyển khoản')->maxLength(10)->placeholder('VD: CAMPE')
                        ->helperText('Không dấu, tối đa 10 ký tự. Nội dung = tiền tố + mã giao dịch (VD: CAMPE CPAY…).'),
                    TextInput::make('account_name')->label('Chủ tài khoản')->required()->maxLength(120)->columnSpanFull()
                        ->helperText('Đúng như đăng ký với ngân hàng, VD: "Công ty TNHH Campe Việt Nam". Hiển thị cho khách cạnh mã QR.'),
                ]),

            Section::make('QR kiểm tra')
                ->description('Quét bằng ứng dụng ngân hàng để kiểm tra tài khoản trước khi bật VietQR (10.000 ₫, nội dung "CAMPE TEST"). Không cần chuyển tiền thật.')
                ->columnSpan(1)
                ->schema([
                    Html::make(fn (Get $get): HtmlString => $this->previewHtml((string) $get('bank_bin'), (string) $get('account_number'))),
                ]),

            Section::make('Tự động xác nhận (SePay)')->visible(fn () => $this->scope === 'default')
                ->description('Không bắt buộc. Nếu không dùng, Quản lý chi nhánh xác nhận từng giao dịch tại Thanh toán → Chuyển khoản cần đối soát; giữ chỗ khi đó là 12 giờ và đơn đồ uống 30 phút.')
                ->columnSpan(2)->columns(2)
                ->schema([
                    Html::make(new HtmlString(
                        '<div class="campe-muted">Trong SePay, tạo webhook cho tài khoản ngân hàng này với kiểu xác thực <strong>API Key</strong> và URL:</div>'
                        .'<code style="display:block;margin-top:.35rem;padding:.5rem .75rem;border-radius:.5rem;background:rgb(0 0 0 / .05);word-break:break-all">'.e(route('payments.webhook', 'vietqr')).'</code>'
                    ))->columnSpanFull(),
                    TextInput::make('sepay_webhook_token')->label('Khóa API SePay')
                        ->password()->revealable()->maxLength(200)->columnSpanFull()
                        ->placeholder(fn (): string => $this->hasToken ? 'Đã lưu — để trống để giữ nguyên khóa hiện tại' : 'Chưa đặt')
                        ->helperText('Dán cùng khóa này vào SePay. Được lưu mã hóa.')
                        ->suffixAction(
                            Action::make('generate')->icon(Heroicon::OutlinedSparkles)->tooltip('Tạo khóa ngẫu nhiên')
                                ->action(fn (Set $set) => $set('sepay_webhook_token', Str::random(40)))
                        ),
                    Toggle::make('clear_token')->label('Xóa khóa đã lưu (tắt tự động xác nhận)')
                        ->visible(fn (): bool => $this->hasToken)->columnSpanFull(),
                ]),
        ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->id('payment-settings-form')
                ->livewireSubmitHandler('save')
                ->footer([
                    Actions::make([
                        Action::make('save')->label('Lưu cấu hình')->submit('save')->keyBindings(['mod+s']),
                    ]),
                ]),
        ]);
    }

    public function save(): void
    {
        $data = $this->form->getState();

        $saved = DomainAction::run(fn () => app(PaymentSettingsService::class)->updateVietQr(auth()->user(), [
            'transfer_prefix' => (string) ($data['transfer_prefix'] ?? ''),
            'enabled' => (bool) $data['enabled'],
            'bank_bin' => (string) $data['bank_bin'],
            'account_number' => (string) $data['account_number'],
            'account_name' => (string) $data['account_name'],
            'sepay_webhook_token' => $data['sepay_webhook_token'] ?? null,
            'clear_token' => (bool) ($data['clear_token'] ?? false),
        ], $this->scope === 'default' ? null : (int) $this->scope), 'Đã lưu cấu hình thanh toán');

        if ($saved) {
            $this->fillForm();
        }
    }

    private function previewHtml(string $bin, string $account): HtmlString
    {
        $account = preg_replace('/\s+/', '', $account) ?? '';

        try {
            $svg = VietQr::svg(VietQr::payload($bin, $account, 10000, 'CAMPE TEST'));
        } catch (InvalidArgumentException) {
            return new HtmlString('<p class="campe-muted">Chọn ngân hàng và nhập số tài khoản để xem mã QR.</p>');
        }

        $bank = e(VietQr::bankName($bin) ?? $bin);

        return new HtmlString('<div style="max-width:14rem;margin:0 auto;padding:.5rem;background:#fff;border-radius:.75rem">'.$svg.'</div>'
            .'<p class="campe-muted" style="text-align:center;margin-top:.5rem">'.$bank.' · '.e($account).'</p>');
    }
}
