<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Extra services, surcharges and discounts added to a stay by staff.
        Schema::create('stay_charges', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('reservation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->string('kind', 16); // charge | discount
            $table->string('description', 160);
            $table->unsignedSmallInteger('quantity')->default(1);
            $table->decimal('unit_price', 12, 2);
            $table->decimal('amount', 12, 2);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('voided_at')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('void_reason')->nullable();
            $table->timestamps();

            $table->index(['reservation_id', 'voided_at']);
        });

        // Issued service invoices (internal, not e-invoices). Each row is an immutable snapshot.
        Schema::create('invoices', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 24)->unique();
            $table->string('type', 16); // booking | checkout | order
            $table->morphs('invoiceable');
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('issued_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('customer_name');
            $table->string('customer_phone', 20)->nullable();
            $table->string('customer_email')->nullable();
            $table->json('lines');
            $table->char('currency', 3)->default('VND');
            $table->decimal('subtotal', 12, 2);
            $table->decimal('surcharge_total', 12, 2)->default(0);
            $table->decimal('discount_total', 12, 2)->default(0);
            $table->decimal('total', 12, 2);
            $table->decimal('paid_total', 12, 2);
            $table->decimal('balance_due', 12, 2);
            $table->string('payment_methods')->nullable();
            $table->timestamp('issued_at');
            $table->timestamps();

            $table->index(['branch_id', 'issued_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoices');
        Schema::dropIfExists('stay_charges');
    }
};
