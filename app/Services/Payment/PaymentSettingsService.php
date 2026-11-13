<?php

declare(strict_types=1);

namespace App\Services\Payment;

use App\Enums\User\Permission;
use App\Exceptions\Domain\PaymentException;
use App\Models\Branch;
use App\Models\PaymentSetting;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Support\VietQr;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/**
 * Admin-editable payment settings stored in `payment_settings`.
 *
 * - The default row (branch_id = null) is authoritative for its gateway;
 *   without one the .env values in config/campe.php apply.
 * - A branch row (VietQR only) gives that branch its own receiving account
 *   while it is enabled; the on/off switch and the SePay key stay global.
 */
final class PaymentSettingsService
{
    public const VIETQR = 'vietqr';

    /** Keys a branch account may override. */
    private const BRANCH_KEYS = ['bank_bin', 'account_number', 'account_name', 'transfer_prefix'];

    /** @var array<string, PaymentSetting|null> */
    private array $rows = [];

    public function __construct(private readonly AuditLogger $audit) {}

    public function row(string $gateway, ?int $branchId = null): ?PaymentSetting
    {
        $key = $gateway.':'.($branchId ?? 'default');

        if (! array_key_exists($key, $this->rows)) {
            $this->rows[$key] = PaymentSetting::query()->where('gateway', $gateway)
                ->when($branchId === null, fn ($q) => $q->whereNull('branch_id'), fn ($q) => $q->where('branch_id', $branchId))
                ->first();
        }

        return $this->rows[$key];
    }

    /** Default config keys stored for a gateway, merged over config/campe.php. @return array<string, mixed> */
    public function configFor(string $gateway): array
    {
        return (array) ($this->row($gateway)?->config ?? []);
    }

    /** Overrides for one branch (its own receiving account), if it has an enabled one. @return array<string, mixed> */
    public function branchOverrides(string $gateway, ?int $branchId): array
    {
        if ($branchId === null) {
            return [];
        }

        $row = $this->row($gateway, $branchId);

        if (! $row?->enabled) {
            return [];
        }

        // An empty prefix on a branch account keeps the default prefix.
        return array_filter(
            array_intersect_key((array) $row->config, array_flip(self::BRANCH_KEYS)),
            fn ($value, string $key) => $key !== 'transfer_prefix' || filled($value),
            ARRAY_FILTER_USE_BOTH,
        );
    }

    /** Stored on/off switch, or null when the gateway has no stored settings. */
    public function enabledFor(string $gateway): ?bool
    {
        return $this->row($gateway)?->enabled;
    }

    /**
     * Effective VietQR settings for the admin form (the key itself is never returned).
     *
     * @return array{enabled: bool, bank_bin: string, account_number: string, account_name: string, transfer_prefix: string, has_token: bool, stored: bool}
     */
    public function vietQr(?int $branchId = null): array
    {
        $default = array_replace((array) config('campe.payments.gateways.vietqr', []), $this->configFor(self::VIETQR));

        if ($branchId !== null) {
            $row = $this->row(self::VIETQR, $branchId);
            $config = (array) ($row?->config ?? []);

            return [
                'enabled' => (bool) $row?->enabled,
                'bank_bin' => (string) ($config['bank_bin'] ?? ''),
                'account_number' => (string) ($config['account_number'] ?? ''),
                'account_name' => (string) ($config['account_name'] ?? ''),
                'transfer_prefix' => (string) ($config['transfer_prefix'] ?? ''),
                'has_token' => filled($default['sepay_webhook_token'] ?? null),
                'stored' => $row !== null,
            ];
        }

        return [
            'enabled' => $this->enabledFor(self::VIETQR) ?? (bool) config('campe.payments.methods.vietqr.enabled'),
            'bank_bin' => (string) ($default['bank_bin'] ?? ''),
            'account_number' => (string) ($default['account_number'] ?? ''),
            'account_name' => (string) ($default['account_name'] ?? ''),
            'transfer_prefix' => (string) ($default['transfer_prefix'] ?? ''),
            'has_token' => filled($default['sepay_webhook_token'] ?? null),
            'stored' => $this->row(self::VIETQR) !== null,
        ];
    }

    /** @return array<int, string> branch id => name, for branches that have their own account */
    public function branchesWithOwnAccount(): array
    {
        return PaymentSetting::query()->where('gateway', self::VIETQR)->whereNotNull('branch_id')
            ->with('branch:id,name')->get()
            ->mapWithKeys(fn (PaymentSetting $s) => [$s->branch_id => $s->branch->name.($s->enabled ? '' : ' (tắt)')])
            ->all();
    }

    /**
     * Save the default account (branchId null) or a branch's own account.
     *
     * @param  array{enabled: bool, bank_bin: string, account_number: string, account_name: string, transfer_prefix?: ?string, sepay_webhook_token?: ?string, clear_token?: bool}  $data
     *                                                                                                                                                                                    An empty `sepay_webhook_token` keeps the current key; `clear_token` removes it (default account only).
     */
    public function updateVietQr(User $actor, array $data, ?int $branchId = null): PaymentSetting
    {
        $this->authorize($actor);

        $bin = trim((string) $data['bank_bin']);
        $account = preg_replace('/\s+/', '', (string) $data['account_number']) ?? '';
        $name = trim((string) $data['account_name']);
        $prefix = strtoupper(trim((string) ($data['transfer_prefix'] ?? '')));

        if (! array_key_exists($bin, VietQr::BANKS) && ! preg_match('/^\d{6}$/', $bin)) {
            throw new PaymentException('Vui lòng chọn ngân hàng (mã BIN NAPAS 6 chữ số).');
        }

        if (! preg_match('/^[A-Za-z0-9]{1,19}$/', $account)) {
            throw new PaymentException('Số tài khoản gồm 1–19 chữ cái hoặc chữ số.');
        }

        if ($name === '' || mb_strlen($name) > 120) {
            throw new PaymentException('Vui lòng nhập tên chủ tài khoản (tối đa 120 ký tự).');
        }

        if ($prefix !== '' && ! preg_match('/^[A-Z0-9]{1,10}$/', $prefix)) {
            throw new PaymentException('Tiền tố nội dung chuyển khoản gồm tối đa 10 chữ cái/chữ số, không dấu.');
        }

        if ($branchId !== null && ! Branch::query()->whereKey($branchId)->exists()) {
            throw new PaymentException('Chi nhánh không tồn tại.');
        }

        return DB::transaction(function () use ($actor, $data, $bin, $account, $name, $prefix, $branchId): PaymentSetting {
            $setting = PaymentSetting::query()->where('gateway', self::VIETQR)
                ->when($branchId === null, fn ($q) => $q->whereNull('branch_id'), fn ($q) => $q->where('branch_id', $branchId))
                ->lockForUpdate()->first() ?? new PaymentSetting;
            $setting->gateway = self::VIETQR;
            $setting->branch_id = $branchId;

            $current = $branchId === null
                ? array_replace((array) config('campe.payments.gateways.vietqr', []), (array) ($setting->config ?? []))
                : (array) ($setting->config ?? []);

            $config = ['bank_bin' => $bin, 'account_number' => $account, 'account_name' => $name, 'transfer_prefix' => $prefix];
            $tokenChanged = false;

            if ($branchId === null) {
                $newToken = trim((string) ($data['sepay_webhook_token'] ?? ''));
                $oldToken = (string) ($current['sepay_webhook_token'] ?? '');
                $config['sepay_webhook_token'] = ! empty($data['clear_token']) ? '' : ($newToken !== '' ? $newToken : $oldToken);
                $tokenChanged = $config['sepay_webhook_token'] !== $oldToken;
            }

            $before = ['enabled' => $setting->enabled, ...array_intersect_key($current, array_flip(self::BRANCH_KEYS))];

            $setting->enabled = (bool) $data['enabled'];
            $setting->config = $config;
            $setting->updated_by = $actor->id;
            $setting->save();

            $this->audit->log('payment_settings.updated', $setting, [
                'gateway' => self::VIETQR,
                'branch_id' => $branchId,
                'before' => $before,
                'after' => ['enabled' => $setting->enabled, 'bank_bin' => $bin, 'account_number' => $account, 'account_name' => $name, 'transfer_prefix' => $prefix],
                'token_changed' => $tokenChanged,
            ], $actor);

            $this->rows = [];

            return $setting;
        });
    }

    /** Remove a branch's own account; the branch falls back to the default account. */
    public function deleteBranchAccount(User $actor, int $branchId): void
    {
        $this->authorize($actor);

        $setting = PaymentSetting::query()->where('gateway', self::VIETQR)->where('branch_id', $branchId)->first();

        if ($setting !== null) {
            $setting->delete();
            $this->audit->log('payment_settings.branch_account_removed', null, ['branch_id' => $branchId], $actor);
        }

        $this->rows = [];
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

    private function authorize(User $actor): void
    {
        if (! $actor->hasPermission(Permission::SettingsManage)) {
            throw new AuthorizationException('Chỉ Quản trị hệ thống mới được thay đổi cấu hình thanh toán.');
        }
    }
}
