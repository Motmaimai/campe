<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Enums\User\Permission;
use App\Filament\NavigationGroup;
use App\Filament\Support\DomainAction;
use App\Services\Payment\PaymentSettingsService;
use App\Support\VietQr;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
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
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedQrCode;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Platform;

    protected static ?string $navigationLabel = 'Payment settings';

    protected static ?string $title = 'Payment settings';

    protected static ?int $navigationSort = 20;

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public bool $hasToken = false;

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
        $current = app(PaymentSettingsService::class)->vietQr();
        $this->hasToken = $current['has_token'];

        $this->form->fill([
            'enabled' => $current['enabled'],
            'bank_bin' => $current['bank_bin'] ?: null,
            'account_number' => $current['account_number'],
            'account_name' => $current['account_name'],
            'sepay_webhook_token' => null,
            'clear_token' => false,
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->columns(3)->components([
            Section::make('VietQR receiving account')
                ->description('Customers scan a NAPAS VietQR code; the amount and the payment reference are pre-filled in their banking app.')
                ->columnSpan(2)->columns(2)
                ->schema([
                    Toggle::make('enabled')->label('Offer VietQR to customers')->columnSpanFull()
                        ->helperText('Shown on stay checkout and drink checkout.'),
                    Select::make('bank_bin')->label('Bank')->required()->searchable()
                        ->options(PaymentSettingsService::bankOptions())->live(),
                    TextInput::make('account_number')->label('Account number')->required()->maxLength(19)
                        ->regex('/^\s*[A-Za-z0-9 ]{1,23}\s*$/')->live(onBlur: true),
                    TextInput::make('account_name')->label('Account holder')->required()->maxLength(120)->columnSpanFull()
                        ->helperText('As registered with the bank, e.g. "Công ty TNHH Campe Việt Nam". Shown to customers next to the QR code.'),
                ]),

            Section::make('Test QR')
                ->description('Scan with your banking app to check the account before turning VietQR on (10.000 ₫, content "CAMPE TEST"). Do not complete the transfer.')
                ->columnSpan(1)
                ->schema([
                    Html::make(fn (Get $get): HtmlString => $this->previewHtml((string) $get('bank_bin'), (string) $get('account_number'))),
                ]),

            Section::make('Automatic confirmation (SePay)')
                ->description('Optional. Without it, a Branch Admin confirms each transfer under Payments → Transfers to reconcile; booking holds then last 12 hours and drink orders 30 minutes.')
                ->columnSpan(2)->columns(2)
                ->schema([
                    Html::make(new HtmlString(
                        '<div class="campe-muted">In SePay, create a webhook for this bank account with authentication <strong>API Key</strong> and URL:</div>'
                        .'<code style="display:block;margin-top:.35rem;padding:.5rem .75rem;border-radius:.5rem;background:rgb(0 0 0 / .05);word-break:break-all">'.e(route('payments.webhook', 'vietqr')).'</code>'
                    ))->columnSpanFull(),
                    TextInput::make('sepay_webhook_token')->label('SePay API key')
                        ->password()->revealable()->maxLength(200)->columnSpanFull()
                        ->placeholder(fn (): string => $this->hasToken ? 'Saved — leave blank to keep the current key' : 'Not set')
                        ->helperText('Paste the same key in SePay. Stored encrypted.')
                        ->suffixAction(
                            Action::make('generate')->icon(Heroicon::OutlinedSparkles)->tooltip('Generate a random key')
                                ->action(fn (Set $set) => $set('sepay_webhook_token', Str::random(40)))
                        ),
                    Toggle::make('clear_token')->label('Remove the saved key (turn off automatic confirmation)')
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
                        Action::make('save')->label('Save settings')->submit('save')->keyBindings(['mod+s']),
                    ]),
                ]),
        ]);
    }

    public function save(): void
    {
        $data = $this->form->getState();

        $saved = DomainAction::run(fn () => app(PaymentSettingsService::class)->updateVietQr(auth()->user(), [
            'enabled' => (bool) $data['enabled'],
            'bank_bin' => (string) $data['bank_bin'],
            'account_number' => (string) $data['account_number'],
            'account_name' => (string) $data['account_name'],
            'sepay_webhook_token' => $data['sepay_webhook_token'] ?? null,
            'clear_token' => (bool) ($data['clear_token'] ?? false),
        ]), 'Payment settings saved');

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
            return new HtmlString('<p class="campe-muted">Choose a bank and enter the account number to see the QR code.</p>');
        }

        $bank = e(VietQr::bankName($bin) ?? $bin);

        return new HtmlString('<div style="max-width:14rem;margin:0 auto;padding:.5rem;background:#fff;border-radius:.75rem">'.$svg.'</div>'
            .'<p class="campe-muted" style="text-align:center;margin-top:.5rem">'.$bank.' · '.e($account).'</p>');
    }
}
