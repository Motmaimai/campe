<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('booking_policies', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('version')->default(1);
            $table->json('rules');
            $table->json('locked_rules');
            $table->timestamps();
        });
        DB::table('booking_policies')->insert(['id' => 1, 'rules' => '{}', 'locked_rules' => '[]']);

        Schema::table('branches', function (Blueprint $table) {
            $table->json('booking_policy_overrides')->nullable();
        });
        Schema::table('reservations', function (Blueprint $table) {
            $table->json('booking_policy_snapshot')->nullable();
        });
        Schema::table('accommodation_rates', function (Blueprint $table) {
            $table->boolean('uses_policy_weekend')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('accommodation_rates', fn (Blueprint $table) => $table->dropColumn('uses_policy_weekend'));
        Schema::table('reservations', fn (Blueprint $table) => $table->dropColumn('booking_policy_snapshot'));
        Schema::table('branches', fn (Blueprint $table) => $table->dropColumn('booking_policy_overrides'));
        Schema::dropIfExists('booking_policies');
    }
};
