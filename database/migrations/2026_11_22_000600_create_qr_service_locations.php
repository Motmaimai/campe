<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('qr_service_locations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->foreignId('accommodation_unit_id')->nullable()->unique()->constrained()->restrictOnDelete();
            $table->string('code', 24);
            $table->string('name', 75);
            $table->string('area', 42)->nullable();
            $table->char('token', 64)->unique();
            $table->boolean('is_active')->default(false);
            $table->unique(['branch_id', 'code']);
            $table->timestamps();
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->foreignId('qr_service_location_id')->nullable()->constrained()->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('orders', fn (Blueprint $table) => $table->dropConstrainedForeignId('qr_service_location_id'));
        Schema::dropIfExists('qr_service_locations');
    }
};
