<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Digital room handover (additive only).
 * - inventory_templates / _items: what to inspect, per accommodation type or a specific unit.
 * - room_handovers / _items: an immutable snapshot per reservation and direction
 *   (check-in, check-out). Frozen once sent for signature (document_hash).
 * - room_handover_signatures: one per signer role; file on the private disk.
 * - room_inspection_incidents: missing/damaged findings; never charged automatically.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_templates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->foreignId('accommodation_type_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('accommodation_unit_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->text('terms')->nullable();
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['branch_id', 'is_active']);
            $table->index(['accommodation_type_id', 'is_active']);
            $table->index(['accommodation_unit_id', 'is_active']);
        });

        Schema::create('inventory_template_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('inventory_template_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('category', 60)->nullable();
            $table->unsignedSmallInteger('standard_quantity')->default(1);
            $table->string('unit', 20)->default('cái');
            $table->string('expected_condition', 24)->default('good');
            $table->boolean('is_required')->default(true);
            $table->string('notes', 255)->nullable();
            $table->string('reference_image_path')->nullable(); // private disk
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('room_handovers', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->foreignId('reservation_id')->constrained()->restrictOnDelete();
            $table->string('type', 16);
            $table->string('status', 24);
            $table->foreignId('check_in_handover_id')->nullable()->constrained('room_handovers')->restrictOnDelete();
            $table->unsignedInteger('version')->default(1);
            $table->char('document_hash', 64)->nullable();
            $table->text('terms')->nullable();
            $table->text('customer_comment')->nullable();
            $table->boolean('customer_refused')->default(false);
            $table->boolean('customer_absent')->default(false);
            $table->char('signing_token_hash', 64)->nullable();
            $table->unsignedInteger('signing_token_version')->nullable();
            $table->timestamp('signing_expires_at')->nullable();
            $table->string('pdf_path')->nullable(); // private disk
            $table->char('pdf_hash', 64)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('locked_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->foreignId('completed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['reservation_id', 'type']);
            $table->index(['branch_id', 'status']);
        });

        Schema::create('room_handover_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('room_handover_id')->constrained()->cascadeOnDelete();
            $table->foreignId('accommodation_unit_id')->nullable()->constrained()->nullOnDelete();
            $table->string('unit_name', 120)->nullable(); // snapshot of the unit's name
            $table->foreignId('source_item_id')->nullable()->constrained('room_handover_items')->nullOnDelete();
            $table->string('name', 120);
            $table->string('category', 60)->nullable();
            $table->string('unit', 20)->default('cái');
            $table->boolean('is_required')->default(true);
            $table->unsignedSmallInteger('expected_quantity')->default(1);
            $table->string('expected_condition', 24)->nullable();
            $table->unsignedSmallInteger('actual_quantity')->nullable();
            $table->string('condition', 24)->nullable();
            $table->string('notes', 255)->nullable();
            $table->json('photo_paths')->nullable(); // private disk
            $table->timestamp('checked_at')->nullable();
            $table->foreignId('checked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['room_handover_id', 'sort_order']);
        });

        Schema::create('room_handover_signatures', function (Blueprint $table) {
            $table->id();
            $table->foreignId('room_handover_id')->constrained()->restrictOnDelete();
            $table->string('signer_role', 16);
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('signer_name', 120);
            $table->string('signature_path'); // private disk
            $table->char('signature_sha256', 64);
            $table->char('document_hash', 64);
            $table->unsignedInteger('document_version');
            $table->string('method', 24);
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->timestamp('signed_at');
            $table->timestamps();

            $table->unique(['room_handover_id', 'signer_role']);
        });

        Schema::create('room_inspection_incidents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->foreignId('reservation_id')->constrained()->restrictOnDelete();
            $table->foreignId('room_handover_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('room_handover_item_id')->nullable()->constrained()->nullOnDelete();
            $table->string('kind', 24);
            $table->string('status', 24);
            $table->string('item_name', 120);
            $table->unsignedSmallInteger('before_quantity')->nullable();
            $table->unsignedSmallInteger('after_quantity')->nullable();
            $table->string('before_condition', 24)->nullable();
            $table->string('after_condition', 24)->nullable();
            $table->text('staff_note')->nullable();
            $table->text('customer_comment')->nullable();
            $table->json('photo_paths')->nullable();
            $table->boolean('after_checkout')->default(false);
            $table->decimal('charge_amount', 12, 2)->nullable();
            $table->foreignId('stay_charge_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('reported_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('resolved_at')->nullable();
            $table->string('resolution_note', 255)->nullable();
            $table->timestamps();

            $table->index(['branch_id', 'status']);
            $table->index(['reservation_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('room_inspection_incidents');
        Schema::dropIfExists('room_handover_signatures');
        Schema::dropIfExists('room_handover_items');
        Schema::dropIfExists('room_handovers');
        Schema::dropIfExists('inventory_template_items');
        Schema::dropIfExists('inventory_templates');
    }
};
