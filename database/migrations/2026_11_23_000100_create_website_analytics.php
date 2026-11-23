<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('analytics_sessions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('source', 24);
            $table->string('campaign', 60)->nullable();
            $table->string('device', 12);
            $table->string('landing', 180);
            $table->timestamp('started_at')->index();
            $table->timestamp('last_seen_at')->index();
        });

        Schema::create('analytics_events', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('session_id')->constrained('analytics_sessions')->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('accommodation_type_id')->nullable()->constrained()->nullOnDelete();
            $table->string('event', 32);
            $table->string('path', 180);
            $table->timestamp('recorded_at');
            $table->index(['branch_id', 'recorded_at', 'event'], 'analytics_branch_event_window');
            $table->index(['recorded_at', 'event']);
        });

        Schema::create('analytics_bookings', function (Blueprint $table): void {
            $table->foreignId('reservation_id')->primary()->constrained()->cascadeOnDelete();
            $table->foreignUuid('session_id')->constrained('analytics_sessions')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('analytics_bookings');
        Schema::dropIfExists('analytics_events');
        Schema::dropIfExists('analytics_sessions');
    }
};
