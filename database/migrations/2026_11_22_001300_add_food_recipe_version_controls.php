<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('food_recipe_versions', function (Blueprint $table): void {
            $table->text('notes')->nullable();
            $table->boolean('enabled')->default(true);
            $table->timestamp('archived_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('food_recipe_versions', fn (Blueprint $table) => $table->dropColumn(['notes', 'enabled', 'archived_at']));
    }
};
