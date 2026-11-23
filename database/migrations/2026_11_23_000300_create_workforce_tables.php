<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workforce_templates', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('name', 100);
            $table->time('starts_at');
            $table->time('ends_at');
            $table->unsignedSmallInteger('break_minutes');
            $table->boolean('paid_break');
            $table->unsignedSmallInteger('early_minutes');
            $table->unsignedSmallInteger('grace_minutes');
            $table->timestamps();
        });
        Schema::create('workforce_shifts', function (Blueprint $table): void {
            $table->id();
            $table->string('swap_code', 20)->unique();
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('template_id')->constrained('workforce_templates')->restrictOnDelete();
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->dateTime('published_at')->nullable();
            $table->index(['user_id', 'starts_at']);
            $table->index(['branch_id', 'starts_at']);
            $table->timestamps();
        });
        Schema::create('workforce_attendance', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('shift_id')->unique()->constrained('workforce_shifts')->restrictOnDelete();
            $table->dateTime('clock_in_at');
            $table->dateTime('clock_out_at')->nullable();
            $table->string('method', 20);
            $table->timestamps();
        });
        Schema::create('workforce_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('shift_id')->constrained('workforce_shifts')->restrictOnDelete();
            $table->string('kind', 20);
            $table->text('reason');
            $table->dateTime('proposed_in')->nullable();
            $table->dateTime('proposed_out')->nullable();
            $table->unsignedSmallInteger('overtime_minutes')->nullable();
            $table->foreignId('reviewer_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->boolean('approved')->nullable();
            $table->timestamps();
        });
        Schema::create('workforce_policies', function (Blueprint $table): void {
            $table->foreignId('branch_id')->primary()->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('radius')->default(100);
            $table->unsignedSmallInteger('accuracy')->default(50);
        });
        Schema::create('workforce_swaps', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->foreignId('offered_shift_id')->constrained('workforce_shifts')->restrictOnDelete();
            $table->foreignId('requested_shift_id')->constrained('workforce_shifts')->restrictOnDelete();
            $table->foreignId('requester_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('recipient_id')->constrained('users')->restrictOnDelete();
            $table->text('reason');
            $table->boolean('accepted')->nullable();
            $table->foreignId('reviewer_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->boolean('approved')->nullable();
            $table->timestamps();
        });
        Schema::create('workforce_qr', function (Blueprint $table): void {
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->string('purpose', 12);
            $table->string('digest', 64);
            $table->dateTime('expires_at');
            $table->primary(['branch_id', 'purpose']);
        });
        Schema::create('workforce_qr_uses', function (Blueprint $table): void {
            $table->string('digest', 64);
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->dateTime('expires_at')->index();
            $table->primary(['digest', 'user_id']);
        });
    }

    public function down(): void
    {
        foreach (['workforce_qr_uses', 'workforce_qr', 'workforce_swaps', 'workforce_policies', 'workforce_requests', 'workforce_attendance', 'workforce_shifts', 'workforce_templates'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
