<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reservations', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('accommodation_type_id')->constrained()->restrictOnDelete();
            $table->date('check_in');
            $table->date('check_out'); // exclusive: [check_in, check_out)
            $table->unsignedSmallInteger('nights');
            $table->unsignedTinyInteger('quantity')->default(1);
            $table->unsignedTinyInteger('guests');
            $table->string('status', 32);
            $table->string('payment_method', 32);
            $table->string('guest_name');
            $table->string('guest_email');
            $table->string('guest_phone', 20);
            $table->text('special_requests')->nullable();
            $table->char('currency', 3)->default('VND');
            $table->decimal('subtotal', 12, 2);
            $table->decimal('discount_total', 12, 2)->default(0);
            $table->decimal('total', 12, 2);
            $table->timestamp('hold_expires_at')->nullable();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamp('checked_in_at')->nullable();
            $table->timestamp('checked_out_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamp('expired_at')->nullable();
            $table->string('cancellation_reason')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('idempotency_key', 64);
            $table->timestamps();

            $table->unique(['user_id', 'idempotency_key']);
            $table->index(['branch_id', 'status', 'check_in']);
            $table->index(['accommodation_type_id', 'status']);
            $table->index(['status', 'hold_expires_at']);
        });

        // One row per occupied night: price snapshot + inventory ledger for availability queries.
        Schema::create('reservation_nights', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reservation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('accommodation_type_id')->constrained()->restrictOnDelete();
            $table->date('date');
            $table->unsignedTinyInteger('quantity');
            $table->decimal('unit_price', 12, 2);

            $table->unique(['reservation_id', 'date']);
            $table->index(['accommodation_type_id', 'date']);
        });

        // Physical unit(s) assigned to a reservation (at booking review or check-in).
        Schema::create('reservation_units', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reservation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('accommodation_unit_id')->constrained()->restrictOnDelete();
            $table->timestamps();

            $table->unique(['reservation_id', 'accommodation_unit_id']);
            $table->index('accommodation_unit_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reservation_units');
        Schema::dropIfExists('reservation_nights');
        Schema::dropIfExists('reservations');
    }
};
