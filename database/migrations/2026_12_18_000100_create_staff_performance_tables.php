<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Staff KPI scorecards and referral commissions (docs/STAFF_PERFORMANCE.md).
 */
return new class extends Migration
{
    public function up(): void
    {
        // One row per branch; absent row = defaults from StaffIncentivePolicyService.
        Schema::create('staff_incentive_policies', function (Blueprint $table): void {
            $table->foreignId('branch_id')->primary()->constrained()->cascadeOnDelete();
            $table->json('kpi_weights');
            $table->unsignedSmallInteger('service_target');
            $table->decimal('sales_target', 12, 2);
            $table->boolean('commission_enabled');
            $table->decimal('commission_rate', 5, 2);
            $table->unsignedSmallInteger('attribution_days');
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('referral_links', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 16)->unique();
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('channel', 20);
            $table->string('label', 80)->nullable();
            $table->unsignedInteger('clicks')->default(0);
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'branch_id']);
        });

        Schema::create('commissions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            // One commission per booking, whoever brought it.
            $table->foreignId('reservation_id')->unique()->constrained()->restrictOnDelete();
            $table->foreignId('referral_link_id')->nullable()->constrained()->nullOnDelete();
            $table->string('source', 16);
            $table->string('channel', 20);
            $table->string('status', 16);
            $table->decimal('base_amount', 12, 2);
            $table->decimal('rate', 5, 2);
            $table->decimal('amount', 12, 2);
            $table->text('note')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('decision_note', 500)->nullable();
            $table->foreignId('paid_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('paid_at')->nullable();
            $table->string('payout_reference', 64)->nullable();
            $table->timestamps();
            $table->index(['branch_id', 'status']);
            $table->index(['user_id', 'status']);
        });

        Schema::create('kpi_scorecards', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->char('period', 7); // YYYY-MM in the branch timezone
            $table->string('status', 12);
            $table->unsignedTinyInteger('manager_rating')->nullable();
            $table->text('manager_note')->nullable();
            $table->foreignId('rated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->json('metrics')->nullable(); // snapshot taken when finalized
            $table->decimal('score', 5, 2)->nullable();
            $table->char('grade', 1)->nullable();
            $table->timestamp('finalized_at')->nullable();
            $table->foreignId('finalized_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['branch_id', 'user_id', 'period']);
        });
    }

    public function down(): void
    {
        foreach (['kpi_scorecards', 'commissions', 'referral_links', 'staff_incentive_policies'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
