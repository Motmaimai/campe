<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('homepage_settings', function (Blueprint $table) {
            $table->string('site_description', 170)->nullable();
            $table->string('site_image_path')->nullable();
            $table->string('google_verification', 255)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('homepage_settings', fn (Blueprint $table) => $table->dropColumn(['site_description', 'site_image_path', 'google_verification']));
    }
};
