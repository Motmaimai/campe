<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Branch POS (counter sales). Additive only:
 * - orders.user_id becomes nullable: a walk-in counter customer has no account
 *   (existing rows keep their owner; online orders still always set it).
 * - orders.channel tells online orders from counter (POS) sales.
 * - orders.created_by is the staff member who rang the sale; POS idempotency
 *   keys are unique per staff member.
 * - payments.tendered_amount records cash handed over (change = tendered − amount).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->foreignId('user_id')->nullable()->change();
            $table->string('channel', 16)->default('online')->after('status');
            $table->foreignId('created_by')->nullable()->after('user_id')->constrained('users')->nullOnDelete();

            $table->unique(['created_by', 'idempotency_key']);
            $table->index(['branch_id', 'channel', 'created_at']);
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->decimal('tendered_amount', 12, 2)->nullable()->after('amount');
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropColumn('tendered_amount');
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex(['branch_id', 'channel', 'created_at']);
            $table->dropUnique(['created_by', 'idempotency_key']);
            $table->dropConstrainedForeignId('created_by');
            $table->dropColumn('channel');
            // user_id stays nullable: counter orders without an account may exist by now.
        });
    }
};
