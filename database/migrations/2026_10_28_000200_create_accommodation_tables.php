<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('accommodation_types', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->string('name');
            $table->string('slug');
            $table->string('kind', 32);
            $table->string('status', 20)->default('active');
            $table->text('description')->nullable();
            $table->unsignedTinyInteger('max_guests');
            $table->string('bed_configuration')->nullable();
            $table->unsignedSmallInteger('size_sqm')->nullable();
            $table->decimal('base_price', 12, 2); // per unit per night
            $table->string('cover_image_path')->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['branch_id', 'slug']);
            $table->index(['branch_id', 'status']);
        });

        Schema::create('accommodation_type_amenity', function (Blueprint $table) {
            $table->foreignId('accommodation_type_id')->constrained()->cascadeOnDelete();
            $table->foreignId('amenity_id')->constrained()->cascadeOnDelete();
            $table->primary(['accommodation_type_id', 'amenity_id']);
        });

        // Physical, individually identifiable units. Active units = sellable inventory.
        Schema::create('accommodation_units', function (Blueprint $table) {
            $table->id();
            $table->foreignId('accommodation_type_id')->constrained()->restrictOnDelete();
            $table->string('code', 32);
            $table->string('name');
            $table->string('status', 20)->default('active');
            $table->string('notes')->nullable();
            $table->timestamps();

            $table->unique(['accommodation_type_id', 'code']);
            $table->index(['accommodation_type_id', 'status']);
        });

        // Seasonal / special-date nightly prices. Highest priority matching rate wins; else base_price.
        Schema::create('accommodation_rates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('accommodation_type_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->date('starts_on');
            $table->date('ends_on'); // inclusive
            $table->decimal('nightly_price', 12, 2);
            // Optional weekday filter (0=Sun … 6=Sat). Null = every night in range.
            $table->json('weekdays')->nullable();
            $table->smallInteger('priority')->default(0);
            $table->timestamps();

            // Explicit name: the generated one is 65 characters, over MySQL/MariaDB's 64-character limit.
            $table->index(['accommodation_type_id', 'starts_on', 'ends_on'], 'accommodation_rates_type_dates_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('accommodation_rates');
        Schema::dropIfExists('accommodation_units');
        Schema::dropIfExists('accommodation_type_amenity');
        Schema::dropIfExists('accommodation_types');
    }
};
