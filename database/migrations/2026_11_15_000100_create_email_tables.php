<?php

declare(strict_types=1);

use App\Support\Email\DefaultEmailTemplates;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('email_templates', function (Blueprint $table): void {
            $table->id();
            $table->string('key', 64)->unique();
            $table->string('name', 120);
            $table->string('group', 32);
            $table->string('subject', 200);
            $table->text('html');
            $table->text('text')->nullable();
            $table->boolean('is_enabled')->default(true);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('email_logs', function (Blueprint $table): void {
            $table->id();
            $table->string('template_key', 64);
            // Same event for the same record is never queued twice.
            $table->string('dedupe_key', 191)->nullable()->unique();
            $table->string('recipient');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->nullableMorphs('subject');
            $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $table->string('subject_line', 200)->nullable();
            $table->string('status', 16);
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->text('error')->nullable();
            $table->json('context')->nullable();
            $table->boolean('is_test')->default(false);
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
            $table->index(['template_key', 'created_at']);
        });

        $now = now();
        foreach (DefaultEmailTemplates::all() as $template) {
            DB::table('email_templates')->insert([...$template, 'is_enabled' => true, 'created_at' => $now, 'updated_at' => $now]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('email_logs');
        Schema::dropIfExists('email_templates');
    }
};
