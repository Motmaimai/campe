<?php

declare(strict_types=1);

use App\Enums\Content\DestinationMode;
use App\Models\DestinationSetting;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('destination_settings', function (Blueprint $table) {
            $table->id();
            $table->string('mode', 16);
            $table->foreignId('featured_branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        DB::table('destination_settings')->insert([
            'id' => DestinationSetting::ID,
            'mode' => DestinationMode::Auto->value,
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('destination_settings');
    }
};
