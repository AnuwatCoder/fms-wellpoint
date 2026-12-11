<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('activity_categories', function (Blueprint $table) {
            $table->id();
            $table->string('slug')->unique();
            $table->string('name');
            $table->text('description')->nullable();
            $table->string('icon')->nullable();
            $table->string('color', 20)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('health_activities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('activity_category_id')->constrained()->restrictOnDelete();
            $table->string('slug')->unique();
            $table->string('name');
            $table->text('description')->nullable();
            $table->string('image_path')->nullable();
            $table->unsignedInteger('points')->default(0);
            $table->unsignedInteger('maximum_points')->nullable();
            $table->enum('frequency', ['once', 'daily', 'weekly', 'monthly', 'unlimited'])->default('once');
            $table->enum('evidence_type', ['photo', 'qr_code', 'step_count', 'manual_check_in', 'admin_confirmation']);
            $table->enum('approval_mode', ['automatic', 'manual', 'risk_based'])->default('manual');
            $table->enum('status', ['draft', 'published', 'archived'])->default('draft');
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->jsonb('configuration')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['status', 'starts_at', 'ends_at']);
        });

        Schema::create('activity_submissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('health_activity_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->uuid('idempotency_key')->unique();
            $table->enum('status', ['pending', 'approved', 'rejected'])->default('pending');
            $table->enum('risk_level', ['low', 'medium', 'high'])->default('low');
            $table->string('evidence_path')->nullable();
            $table->char('evidence_sha256', 64)->nullable()->index();
            $table->jsonb('submission_data')->nullable();
            $table->timestamp('submitted_at');
            $table->timestamp('reviewed_at')->nullable();
            $table->text('review_note')->nullable();
            $table->timestamps();

            $table->index(['status', 'risk_level', 'submitted_at']);
            $table->index(['user_id', 'submitted_at']);
        });

        Schema::create('challenges', function (Blueprint $table) {
            $table->id();
            $table->string('slug')->unique();
            $table->string('name');
            $table->text('description')->nullable();
            $table->enum('period_type', ['daily', 'weekly', 'monthly', 'custom']);
            $table->enum('scope_type', ['individual', 'team', 'department']);
            $table->enum('metric', ['verified_steps', 'wellpoints', 'activity_count', 'streak_days']);
            $table->unsignedBigInteger('target_value');
            $table->unsignedInteger('bonus_points')->default(0);
            $table->timestamp('starts_at');
            $table->timestamp('ends_at');
            $table->enum('status', ['draft', 'published', 'completed', 'cancelled'])->default('draft');
            $table->jsonb('configuration')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['status', 'starts_at', 'ends_at']);
        });

        Schema::create('challenge_participants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('challenge_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('department_id')->nullable()->constrained()->nullOnDelete();
            $table->string('team_name')->nullable();
            $table->enum('status', ['joined', 'completed', 'withdrawn'])->default('joined');
            $table->timestamp('joined_at');
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->unique(['challenge_id', 'user_id']);
            $table->index(['challenge_id', 'status']);
        });

        Schema::create('challenge_progress', function (Blueprint $table) {
            $table->id();
            $table->foreignId('challenge_participant_id')->constrained()->cascadeOnDelete();
            $table->date('period_start');
            $table->unsignedBigInteger('current_value')->default(0);
            $table->decimal('progress_percent', 6, 2)->default(0);
            $table->timestamp('calculated_at')->nullable();
            $table->jsonb('calculation_data')->nullable();
            $table->timestamps();

            $table->unique(['challenge_participant_id', 'period_start'], 'challenge_progress_participant_period_unique');
        });

        Schema::create('badges', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->string('name');
            $table->text('description')->nullable();
            $table->string('image_path')->nullable();
            $table->jsonb('rule_configuration');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('user_badges', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('badge_id')->constrained()->cascadeOnDelete();
            $table->nullableMorphs('source');
            $table->timestamp('awarded_at');
            $table->jsonb('award_data')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'badge_id']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE health_activities ADD CONSTRAINT health_activities_valid_period CHECK (ends_at IS NULL OR starts_at IS NULL OR ends_at > starts_at)');
            DB::statement('ALTER TABLE challenges ADD CONSTRAINT challenges_valid_period CHECK (ends_at > starts_at)');
            DB::statement('ALTER TABLE challenge_progress ADD CONSTRAINT challenge_progress_valid_percent CHECK (progress_percent >= 0 AND progress_percent <= 100)');
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('user_badges');
        Schema::dropIfExists('badges');
        Schema::dropIfExists('challenge_progress');
        Schema::dropIfExists('challenge_participants');
        Schema::dropIfExists('challenges');
        Schema::dropIfExists('activity_submissions');
        Schema::dropIfExists('health_activities');
        Schema::dropIfExists('activity_categories');
    }
};
