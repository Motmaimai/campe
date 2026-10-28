<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One row per payment attempt. The payable (reservation/order) never stores payment status.
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 24)->unique(); // our reference, shown to customers for transfers
            $table->morphs('payable');
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('method', 32);
            $table->string('gateway', 32);
            $table->string('status', 32);
            $table->decimal('amount', 12, 2);
            $table->char('currency', 3)->default('VND');
            $table->string('provider_reference', 128)->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('succeeded_at')->nullable();
            $table->timestamp('failed_at')->nullable();
            $table->string('failure_reason')->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['gateway', 'provider_reference']);
            $table->index(['branch_id', 'status', 'succeeded_at']);
            $table->index(['status', 'expires_at']);
        });

        // Webhook ledger: guarantees each provider event is processed at most once.
        Schema::create('payment_events', function (Blueprint $table) {
            $table->id();
            $table->string('gateway', 32);
            $table->string('event_id', 128);
            $table->foreignId('payment_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 64);
            $table->json('payload');
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();

            $table->unique(['gateway', 'event_id']);
        });

        Schema::create('refunds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payment_id')->constrained()->restrictOnDelete();
            $table->decimal('amount', 12, 2);
            $table->string('status', 20);
            $table->string('reason');
            $table->string('provider_reference', 128)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('refunds');
        Schema::dropIfExists('payment_events');
        Schema::dropIfExists('payments');
    }
};
