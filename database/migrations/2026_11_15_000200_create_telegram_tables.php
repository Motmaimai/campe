<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A bot + chat that receives staff notifications. bot_token is encrypted at rest.
        Schema::create('telegram_channels', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 120);
            $table->text('bot_token');
            $table->string('bot_username', 64)->nullable();
            $table->string('chat_id', 64);
            $table->foreignId('branch_id')->nullable()->constrained()->cascadeOnDelete(); // null = every branch
            $table->json('events');
            $table->boolean('is_enabled')->default(true);
            $table->timestamp('last_checked_at')->nullable();
            $table->string('last_status', 16)->nullable();
            $table->string('last_error')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('telegram_messages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('telegram_channel_id')->constrained()->cascadeOnDelete();
            $table->string('event', 64);
            $table->string('dedupe_key', 191)->nullable()->unique();
            $table->nullableMorphs('subject');
            $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $table->text('text');
            $table->string('status', 16);
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->string('error', 500)->nullable();
            $table->string('telegram_message_id', 32)->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('telegram_messages');
        Schema::dropIfExists('telegram_channels');
    }
};
