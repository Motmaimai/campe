<?php

declare(strict_types=1);

namespace Tests\Feature\Payment;

use App\Enums\Payment\PaymentMethod;
use App\Exceptions\Domain\PaymentException;
use App\Filament\Pages\PaymentSettings;
use App\Models\AuditLog;
use App\Models\PaymentSetting;
use App\Models\User;
use App\Services\Payment\PaymentGatewayManager;
use App\Services\Payment\PaymentService;
use App\Services\Payment\PaymentSettingsService;
use App\Support\VietQr;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Concerns\BuildsCampeFixtures;
use Tests\TestCase;

final class PaymentSettingsTest extends TestCase
{
    use BuildsCampeFixtures;
    use RefreshDatabase;

    /** @param array<string, mixed> $overrides */
    private function save(array $overrides = [], ?User $actor = null): PaymentSetting
    {
        $setting = app(PaymentSettingsService::class)->updateVietQr($actor ?? User::factory()->superAdmin()->create(), array_merge([
            'enabled' => true,
            'bank_bin' => '970422',
            'account_number' => '0981 772 022',
            'account_name' => 'Công ty TNHH Campe Việt Nam',
            'sepay_webhook_token' => null,
        ], $overrides));

        // Services resolved later in the test must see the new settings.
        $this->app->forgetScopedInstances();

        return $setting;
    }

    public function test_saved_settings_override_env_and_drive_the_qr_code(): void
    {
        $this->save();

        $payment = $this->book($this->accommodationType(price: '500000.00'), $this->stay(10, 1), method: PaymentMethod::VietQr)->payments()->sole();
        $instruction = app(PaymentService::class)->instructionFor($payment);

        $this->assertSame(VietQr::payload('970422', '0981772022', 500000, $payment->reference), $instruction->qrPayload);
        $this->assertSame('MB Bank', $instruction->details['Bank']);
        $this->assertSame('CÔNG TY TNHH CAMPE VIỆT NAM', $instruction->details['Account name']);
    }

    public function test_disabling_in_the_admin_hides_vietqr_even_when_env_enables_it(): void
    {
        $this->assertTrue((bool) config('campe.payments.methods.vietqr.enabled'));

        $this->save(['enabled' => false]);

        $this->assertNotContains(PaymentMethod::VietQr, app(PaymentGatewayManager::class)->availableMethods());
    }

    public function test_token_is_encrypted_kept_when_blank_and_removable(): void
    {
        $this->save(['sepay_webhook_token' => 'secret-sepay-key-123']);

        $raw = (string) DB::table('payment_settings')->where('gateway', 'vietqr')->value('config');
        $this->assertStringNotContainsString('secret-sepay-key-123', $raw);
        $this->assertStringNotContainsString('0981772022', $raw);
        $this->assertTrue(app(PaymentSettingsService::class)->vietQr()['has_token']);
        $this->assertTrue(app(PaymentGatewayManager::class)->confirmsAutomatically(PaymentMethod::VietQr));

        $this->save(['account_name' => 'Campe JSC']); // blank token keeps the saved one
        $this->assertTrue(app(PaymentSettingsService::class)->vietQr()['has_token']);

        $this->save(['clear_token' => true]);
        $this->assertFalse(app(PaymentSettingsService::class)->vietQr()['has_token']);
        $this->assertFalse(app(PaymentGatewayManager::class)->confirmsAutomatically(PaymentMethod::VietQr));

        $log = AuditLog::query()->where('action', 'payment_settings.updated')->latest('id')->firstOrFail();
        $this->assertStringNotContainsString('secret-sepay-key-123', (string) json_encode($log->properties));
    }

    public function test_invalid_account_details_are_rejected(): void
    {
        $this->expectException(PaymentException::class);
        $this->save(['account_number' => '0981-772-022']);
    }

    public function test_only_super_admins_can_change_or_open_payment_settings(): void
    {
        $branchAdmin = User::factory()->branchAdmin($this->branch())->create();

        try {
            $this->save(actor: $branchAdmin);
            $this->fail('Branch Admins must not change payment settings.');
        } catch (AuthorizationException) {
        }

        $this->actingAs($branchAdmin)->get('/admin/payment-settings')->assertForbidden();
        $this->actingAs(User::factory()->superAdmin()->create())->get('/admin/payment-settings')->assertOk()->assertSee('Tài khoản nhận VietQR');
    }

    public function test_admin_page_saves_the_form(): void
    {
        $this->actingAs(User::factory()->superAdmin()->create());

        Livewire::test(PaymentSettings::class)
            ->set('data.enabled', true)
            ->set('data.bank_bin', '970407')
            ->set('data.account_number', '1903 5555 0000')
            ->set('data.account_name', 'Campe Viet Nam')
            ->call('save')
            ->assertHasNoErrors();

        $this->app->forgetScopedInstances();
        $current = app(PaymentSettingsService::class)->vietQr();
        $this->assertSame('970407', $current['bank_bin']);
        $this->assertSame('190355550000', $current['account_number']);
        $this->assertTrue($current['stored']);
    }

    public function test_admin_page_saves_a_branch_account_with_prefix(): void
    {
        $this->actingAs(User::factory()->superAdmin()->create());
        $branch = $this->branch();

        Livewire::test(PaymentSettings::class)
            ->set('data.scope', (string) $branch->id)
            ->set('data.enabled', true)
            ->set('data.bank_bin', '970422')
            ->set('data.account_number', '777888999')
            ->set('data.account_name', 'Campe Chi nhanh')
            ->set('data.transfer_prefix', 'cpdl')
            ->call('save')
            ->assertHasNoErrors();

        $this->app->forgetScopedInstances();
        $own = app(PaymentSettingsService::class)->vietQr($branch->id);
        $this->assertTrue($own['stored']);
        $this->assertSame('777888999', $own['account_number']);
        $this->assertSame('CPDL', $own['transfer_prefix']);
        $this->assertNotSame('777888999', app(PaymentSettingsService::class)->vietQr()['account_number']); // default untouched
    }
}
