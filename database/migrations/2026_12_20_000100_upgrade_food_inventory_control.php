<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Stock control becomes a three-way mode (off / track / enforce) instead of a
 * boolean, balances keep a running average cost so stock may go negative
 * while still valuing issues, and each balance may carry a reorder level.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('food_inventory_settings', function (Blueprint $table): void {
            $table->string('mode', 16)->default('off');
        });
        DB::table('food_inventory_settings')->where('enforced', true)->update(['mode' => 'enforce']);
        Schema::table('food_inventory_settings', fn (Blueprint $table) => $table->dropColumn('enforced'));

        Schema::table('food_balances', function (Blueprint $table): void {
            $table->decimal('avg_cost', 24, 8)->default(0);
            $table->decimal('min_level', 20, 6)->nullable();
        });
        DB::table('food_balances')->where('on_hand', '>', 0)->update(['avg_cost' => DB::raw('value / on_hand')]);
    }

    public function down(): void
    {
        Schema::table('food_balances', fn (Blueprint $table) => $table->dropColumn(['avg_cost', 'min_level']));
        Schema::table('food_inventory_settings', function (Blueprint $table): void {
            $table->boolean('enforced')->default(false);
        });
        DB::table('food_inventory_settings')->where('mode', 'enforce')->update(['enforced' => true]);
        Schema::table('food_inventory_settings', fn (Blueprint $table) => $table->dropColumn('mode'));
    }
};
