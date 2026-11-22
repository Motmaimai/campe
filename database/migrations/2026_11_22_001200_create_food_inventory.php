<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('food_ingredients', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('name');
            $table->string('unit', 24);
            $table->boolean('tracked')->default(true);
        });

        Schema::create('food_inventory_settings', function (Blueprint $table): void {
            $table->foreignId('branch_id')->primary()->constrained()->restrictOnDelete();
            $table->boolean('enforced')->default(false);
        });

        Schema::create('food_balances', function (Blueprint $table): void {
            $this->ingredientScope($table);
            $table->decimal('on_hand', 20, 6)->default(0);
            $table->decimal('reserved', 20, 6)->default(0);
            $table->decimal('value', 24, 8)->default(0);
            $table->unique(['branch_id', 'ingredient_id']);
        });

        Schema::create('food_recipe_versions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->foreignId('variant_id')->constrained('product_variants')->restrictOnDelete();
            $table->unsignedInteger('version');
            $table->json('lines');
            $table->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('published_at');
            $table->unique(['branch_id', 'variant_id', 'version'], 'food_recipe_scope_version');
        });

        Schema::create('food_order_allocations', function (Blueprint $table): void {
            $this->ingredientScope($table);
            $table->foreignId('order_id')->constrained()->restrictOnDelete();
            $table->decimal('quantity', 20, 6);
            $table->string('status', 16);
            $table->json('recipe_snapshot');
            $table->unique(['order_id', 'ingredient_id']);
        });

        Schema::create('food_movements', function (Blueprint $table): void {
            $this->ingredientScope($table);
            $table->foreignId('order_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('event_key', 100)->unique();
            $table->string('kind', 20);
            $table->decimal('quantity', 20, 6);
            $table->decimal('value', 24, 8);
            $table->string('reason')->nullable();
            $table->timestamp('created_at');
            $table->index(['branch_id', 'created_at']);
            $table->index(['branch_id', 'ingredient_id', 'id'], 'food_movements_ingredient_history');
        });

        Schema::create('food_usage_measurements', function (Blueprint $table): void {
            $this->ingredientScope($table);
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->date('business_date');
            $table->decimal('quantity', 20, 6);
            $table->string('source');
            $table->timestamp('created_at');
            $table->unique(['branch_id', 'ingredient_id', 'business_date'], 'food_measurement_per_day');
        });

        Schema::table('order_items', function (Blueprint $table): void {
            $table->json('food_recipe_snapshot')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('order_items', fn (Blueprint $table) => $table->dropColumn('food_recipe_snapshot'));
        foreach (['food_usage_measurements', 'food_movements', 'food_order_allocations', 'food_recipe_versions', 'food_balances', 'food_inventory_settings', 'food_ingredients'] as $table) {
            Schema::dropIfExists($table);
        }
    }

    private function ingredientScope(Blueprint $table): void
    {
        $table->id();
        $table->foreignId('branch_id')->constrained()->restrictOnDelete();
        $table->foreignId('ingredient_id')->constrained('food_ingredients')->restrictOnDelete();
    }
};
