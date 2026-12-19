<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('requires_health_profile')->default(false);
        });

        Schema::table('user_profiles', function (Blueprint $table) {
            $table->string('leaderboard_alias', 40)->nullable();
            $table->text('weight_kg')->nullable();
            $table->text('height_cm')->nullable();
            $table->text('age')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('user_profiles', function (Blueprint $table) {
            $table->dropColumn(['leaderboard_alias', 'weight_kg', 'height_cm', 'age']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('requires_health_profile');
        });
    }
};
