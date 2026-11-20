<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Homepage configuration (one row, written only by HomepageSettingsService).
 * Additive: no existing table changes. Default mode "auto" keeps today's
 * multi-branch homepage for any site that already has two or more branches.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('homepage_settings', function (Blueprint $table) {
            $table->id();
            $table->string('mode', 16)->default('auto');
            $table->foreignId('featured_branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->string('hero_title', 120)->nullable();
            $table->string('hero_subtitle', 255)->nullable();
            $table->string('hero_image_path')->nullable();
            $table->string('cta_label', 40)->nullable();
            $table->string('cta_url', 255)->nullable();
            $table->json('featured_amenity_ids')->nullable();
            $table->json('featured_accommodation_type_ids')->nullable();
            $table->json('sections')->nullable();
            $table->string('seo_title', 70)->nullable();
            $table->string('seo_description', 170)->nullable();
            $table->string('seo_image_path')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('homepage_settings');
    }
};
