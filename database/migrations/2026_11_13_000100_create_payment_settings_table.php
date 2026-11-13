<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Admin-editable payment gateway settings (one row per gateway). The config
 * column is encrypted (it can hold webhook tokens). A row overrides the
 * matching .env values; without a row, .env still applies.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_settings', function (Blueprint $table): void {
            $table->id();
            $table->string('gateway', 32)->unique();
            $table->boolean('enabled')->default(false);
            $table->text('config')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // Carry an existing .env VietQR setup into the database so it can be edited in the admin.
        $env = (array) config('campe.payments.gateways.vietqr', []);

        if (filled($env['bank_bin'] ?? null) && filled($env['account_number'] ?? null)) {
            DB::table('payment_settings')->insert([
                'gateway' => 'vietqr',
                'enabled' => (bool) config('campe.payments.methods.vietqr.enabled'),
                'config' => Crypt::encryptString((string) json_encode([
                    'bank_bin' => (string) $env['bank_bin'],
                    'account_number' => (string) $env['account_number'],
                    'account_name' => (string) ($env['account_name'] ?? ''),
                    'sepay_webhook_token' => (string) ($env['sepay_webhook_token'] ?? ''),
                ])),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_settings');
    }
};
