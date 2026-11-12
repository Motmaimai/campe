<?php

declare(strict_types=1);

namespace App\Services\Payment;

use App\Enums\User\Permission;
use App\Exceptions\Domain\PaymentException;
use App\Models\PaymentSetting;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Support\VietQr;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/**
 * Admin-editable payment settings stored in `payment_settings`. A stored row
 * is authoritative for its gateway; without one the .env values in
 * config/campe.php apply (fresh installs, tests).
 */
final class PaymentSettingsService
{
    public const VIETQR = 'vietqr';

    /** @var array<string, PaymentSetting|null> */
    private array $rows = [];

    public function __construct(private readonly AuditLogger $audit) {}

    public function row(string $gateway): ?PaymentSetting
    {
        if (! array_key_exists($gateway, $this->rows)) {
            $this->rows[$gateway] = PaymentSetting::query()->where('gateway', $gateway)->first();
        }

        return $this->rows[$gateway];
    }

    /** Config keys stored for a gateway, to be merged over config/campe.php. @return array<string, mixed> */
    public function configFor(string $gateway): array
    {
        return (array) ($this->row($gateway)?->config ?? []);
    }

    /** Stored on/off switch, or null when the gateway has no stored settings. */
    public function enabledFor(string $gateway): ?bool
    {
        return $this->row($gateway)?->enabled;
    }

    /**
     * Effective VietQR settings for the admin form (the token itself is never returned).
     *
     * @return array{enabled: bool, bank_bin: string, account_number: string, account_name: string, has_token: bool, stored: bool}
     */
    public function vietQr(): array
    {
        $config = array_replace((array) config('campe.payments.gateways.vietqr', []), $this->configFor(self::VIETQR));

        return [
            'enabled' => $this->enabledFor(self::VIETQR) ?? (bool) config('campe.payments.methods.vietqr.enabled'),
            'bank_bin' => (string) ($config['bank_bin'] ?? ''),
            'account_number' => (string) ($config['account_number'] ?? ''),
            'account_name' => (string) ($config['account_name'] ?? ''),
            'has_token' => filled($config['sepay_webhook_token'] ?? null),
            'stored' => $this->row(self::VIETQR) !== null,
        ];
    }

    /**
     * @param  array{enabled: bool, bank_bin: string, account_number: string, account_name: string, sepay_webhook_token?: ?string, clear_token?: bool}  $data
     *                                                                                                                                                         `sepay_webhook_token` null/empty keeps the current token; `clear_token` removes it.
     */
    public function updateVietQr(User $actor, array $data): PaymentSetting
    {
        if (! $actor->hasPermission(Permission::SettingsManage)) {
            throw new AuthorizationException('Only Super Admins can change payment settings.');
        }

        $bin = trim((string) $data['bank_bin']);
        $account = preg_replace('/\s+/', '', (string) $data['account_number']) ?? '';
        $name = trim((string) $data['account_name']);

        if (! preg_match('/^\d{6}$/', $bin)) {
            throw new PaymentException('Choose a bank (6-digit NAPAS BIN).');
        }

        if (! preg_match('/^[A-Za-z0-9]{1,19}$/', $account)) {
            throw new PaymentException('The account number must be 1–19 letters or digits.');
        }

        if ($name === '' || mb_strlen($name) > 120) {
            throw new PaymentException('Enter the account holder name (up to 120 characters).');
        }

        return DB::transaction(function () use ($actor, $data, $bin, $account, $name): PaymentSetting {
            $setting = PaymentSetting::query()->where('gateway', self::VIETQR)->lockForUpdate()->first() ?? new PaymentSetting(['gateway' => self::VIETQR]);
            $setting->gateway = self::VIETQR;

            $current = array_replace((array) config('campe.payments.gateways.vietqr', []), (array) ($setting->config ?? []));
            $newToken = trim((string) ($data['sepay_webhook_token'] ?? ''));
            $token = ! empty($data['clear_token']) ? '' : ($newToken !== '' ? $newToken : (string) ($current['sepay_webhook_token'] ?? ''));

            $before = ['enabled' => $setting->enabled, 'bank_bin' => $current['bank_bin'] ?? null, 'account_number' => $current['account_number'] ?? null, 'account_name' => $current['account_name'] ?? null];

            $setting->enabled = (bool) $data['enabled'];
            $setting->config = ['bank_bin' => $bin, 'account_number' => $account, 'account_name' => $name, 'sepay_webhook_token' => $token];
            $setting->updated_by = $actor->id;
            $setting->save();

            $this->audit->log('payment_settings.updated', $setting, [
                'gateway' => self::VIETQR,
                'before' => $before,
                'after' => ['enabled' => $setting->enabled, 'bank_bin' => $bin, 'account_number' => $account, 'account_name' => $name],
                'token_changed' => $token !== (string) ($current['sepay_webhook_token'] ?? ''),
            ], $actor);

            $this->rows = [];

            return $setting;
        });
    }

    /** @return array<string, string> BIN => "Bank (BIN)" for selects */
    public static function bankOptions(): array
    {
        $options = [];
        foreach (VietQr::BANKS as $bin => $name) {
            $options[$bin] = "{$name} ({$bin})";
        }
        asort($options);

        return $options;
    }
}
