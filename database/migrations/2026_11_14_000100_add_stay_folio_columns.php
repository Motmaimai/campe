<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Stay folio: drink orders charged to a stay, online check-in/check-out
 * requests, payment purpose (booking / balance / order), and VietQR accounts
 * per branch. Additive only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            // The stay an order belongs to (charged to the stay, or simply delivered to it).
            $table->foreignId('reservation_id')->nullable()->after('user_id')->constrained()->nullOnDelete();
            $table->index(['reservation_id', 'status']);
        });

        Schema::table('reservations', function (Blueprint $table): void {
            $table->timestamp('checkin_requested_at')->nullable()->after('confirmed_at');
            $table->json('checkin_details')->nullable()->after('checkin_requested_at');
            $table->timestamp('checkout_requested_at')->nullable()->after('checked_in_at');
            $table->foreignId('checked_in_by')->nullable()->after('checked_out_at')->constrained('users')->nullOnDelete();
            $table->foreignId('checked_out_by')->nullable()->after('checked_in_by')->constrained('users')->nullOnDelete();
        });

        Schema::table('payments', function (Blueprint $table): void {
            $table->string('purpose', 32)->default('initial')->after('method');
        });

        Schema::table('payment_settings', function (Blueprint $table): void {
            // null = default account for every branch without its own.
            $table->foreignId('branch_id')->nullable()->after('gateway')->constrained()->cascadeOnDelete();
            $table->dropUnique(['gateway']);
            $table->unique(['gateway', 'branch_id'], 'payment_settings_gateway_branch_unique');
        });
    }

    public function down(): void
    {
        Schema::table('payment_settings', function (Blueprint $table): void {
            $table->dropUnique('payment_settings_gateway_branch_unique');
            $table->dropConstrainedForeignId('branch_id');
            $table->unique('gateway');
        });
        Schema::table('payments', fn (Blueprint $table) => $table->dropColumn('purpose'));
        Schema::table('reservations', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('checked_out_by');
            $table->dropConstrainedForeignId('checked_in_by');
            $table->dropColumn(['checkin_requested_at', 'checkin_details', 'checkout_requested_at']);
        });
        Schema::table('orders', function (Blueprint $table): void {
            $table->dropIndex(['reservation_id', 'status']);
            $table->dropConstrainedForeignId('reservation_id');
        });
    }
};
