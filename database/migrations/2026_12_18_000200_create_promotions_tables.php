<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Promotions and discount codes (docs/PROMOTIONS.md). Discounts land in the
 * existing `discount_total` of reservations / orders; each use is one
 * `promotion_redemptions` row, released (not deleted) when the booking or
 * order is cancelled.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('promotions', function (Blueprint $table): void {
            $table->id();
            // NULL = whole platform (Super Admin only).
            $table->foreignId('branch_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('name', 120);
            $table->string('description', 500)->nullable();
            // NULL = applied automatically; otherwise the customer types it (stored upper-case).
            $table->string('code', 32)->nullable()->unique();
            $table->string('discount_type', 16);
            $table->decimal('discount_value', 12, 2);
            $table->decimal('max_discount', 12, 2)->nullable();
            $table->decimal('min_subtotal', 12, 2)->nullable();
            $table->json('channels');
            $table->json('accommodation_type_ids')->nullable();
            $table->json('menu_category_ids')->nullable();
            $table->json('product_ids')->nullable();
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->unsignedInteger('usage_limit')->nullable();
            $table->unsignedInteger('per_customer_limit')->nullable();
            // Applied (not released) redemptions; changed only under a row lock.
            $table->unsignedInteger('used_count')->default(0);
            $table->boolean('is_stackable')->default(false);
            $table->smallInteger('priority')->default(0);
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['is_active', 'branch_id']);
        });

        Schema::create('promotion_redemptions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('promotion_id')->constrained()->restrictOnDelete();
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->string('redeemable_type', 32);
            $table->unsignedBigInteger('redeemable_id');
            $table->string('channel', 16);
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            // "u:<user id>" or "p:<sha256 of phone digits>" — what per-customer limits count.
            $table->string('customer_key', 80)->nullable();
            $table->string('code', 32)->nullable();
            $table->decimal('subtotal', 12, 2);
            $table->decimal('amount', 12, 2);
            $table->string('status', 16);
            $table->timestamp('released_at')->nullable();
            $table->timestamps();
            $table->unique(['promotion_id', 'redeemable_type', 'redeemable_id'], 'promo_redemptions_unique');
            $table->index(['redeemable_type', 'redeemable_id'], 'promo_redemptions_redeemable');
            $table->index(['promotion_id', 'customer_key', 'status'], 'promo_redemptions_customer');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('promotion_redemptions');
        Schema::dropIfExists('promotions');
    }
};
