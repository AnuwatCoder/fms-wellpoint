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
        Schema::create('walking_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->uuid('client_session_id')->unique();
            $table->enum('status', ['active', 'paused', 'completed', 'discarded', 'pending_sync'])->default('active');
            $table->timestamp('started_at');
            $table->timestamp('ended_at')->nullable();
            $table->unsignedInteger('active_seconds')->default(0);
            $table->unsignedInteger('estimated_steps')->default(0);
            $table->unsignedInteger('distance_meters')->default(0);
            $table->decimal('estimated_calories', 8, 2)->default(0);
            $table->boolean('is_estimate')->default(true);
            $table->jsonb('sensor_summary')->nullable();
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'started_at']);
            $table->index(['status', 'synced_at']);
        });

        Schema::create('step_evidences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('provider', 50);
            $table->date('evidence_date');
            $table->string('file_path');
            $table->char('file_sha256', 64)->unique();
            $table->string('perceptual_hash', 128)->nullable()->index();
            $table->unsignedInteger('ocr_steps')->nullable();
            $table->date('ocr_date')->nullable();
            $table->decimal('ocr_confidence', 5, 4)->nullable();
            $table->jsonb('ocr_payload')->nullable();
            $table->unsignedInteger('confirmed_steps');
            $table->enum('status', ['pending', 'approved', 'rejected'])->default('pending');
            $table->enum('risk_level', ['low', 'medium', 'high'])->default('low');
            $table->decimal('risk_score', 5, 2)->default(0);
            $table->text('review_note')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['status', 'risk_level', 'created_at']);
            $table->index(['user_id', 'evidence_date']);
        });

        Schema::create('step_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->date('activity_date');
            $table->unsignedInteger('total_steps')->default(0);
            $table->unsignedInteger('verified_steps')->default(0);
            $table->enum('source_strategy', ['evidence', 'walking_session', 'maximum_verified'])->default('maximum_verified');
            $table->jsonb('source_summary')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'activity_date']);
            $table->index(['activity_date', 'verified_steps']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE walking_sessions ADD CONSTRAINT walking_sessions_nonnegative_values CHECK (active_seconds >= 0 AND estimated_steps >= 0 AND distance_meters >= 0 AND estimated_calories >= 0)');
            DB::statement('ALTER TABLE step_evidences ADD CONSTRAINT step_evidences_valid_confidence CHECK (ocr_confidence IS NULL OR (ocr_confidence >= 0 AND ocr_confidence <= 1))');
            DB::statement('ALTER TABLE step_evidences ADD CONSTRAINT step_evidences_valid_risk CHECK (risk_score >= 0 AND risk_score <= 100)');
            DB::statement('ALTER TABLE step_records ADD CONSTRAINT step_records_verified_not_above_total CHECK (verified_steps <= total_steps)');
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('step_records');
        Schema::dropIfExists('step_evidences');
        Schema::dropIfExists('walking_sessions');
    }
};
