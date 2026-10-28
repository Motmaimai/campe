<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('branch_scenes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('status', 20)->default('draft');
            // True until a surveyed model of the real site is uploaded. Shown to visitors.
            $table->boolean('is_demonstration')->default(true);
            $table->string('environment', 32)->default('pine_highland');
            $table->string('model_path')->nullable(); // optional GLB on the public disk
            $table->string('model_attribution')->nullable();
            $table->decimal('camera_x', 8, 2)->default(38);
            $table->decimal('camera_y', 8, 2)->default(30);
            $table->decimal('camera_z', 8, 2)->default(38);
            $table->timestamps();
        });

        Schema::create('scene_hotspots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_scene_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 32);
            $table->string('label');
            $table->text('description')->nullable();
            $table->decimal('position_x', 8, 2);
            $table->decimal('position_y', 8, 2)->default(0);
            $table->decimal('position_z', 8, 2);
            $table->foreignId('accommodation_type_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('accommodation_unit_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        // Reviews are tied to a completed stay so every published review is from a verified guest.
        Schema::create('reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('reservation_id')->unique()->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('rating');
            $table->string('title')->nullable();
            $table->text('body');
            $table->string('status', 20)->default('pending');
            $table->timestamp('published_at')->nullable();
            $table->foreignId('moderated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['branch_id', 'status', 'published_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reviews');
        Schema::dropIfExists('scene_hotspots');
        Schema::dropIfExists('branch_scenes');
    }
};
