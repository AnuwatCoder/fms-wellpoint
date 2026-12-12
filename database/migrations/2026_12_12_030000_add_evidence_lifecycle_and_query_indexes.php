<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('evidence_file_deletions', function (Blueprint $table) {
            $table->id();
            $table->string('path')->unique();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('account_deletion_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('resolved_at')->nullable();
            $table->string('reference', 80)->nullable();
            $table->index(['user_id', 'resolved_at']);
        });

        foreach (['step_evidences', 'activity_submissions'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->timestamp('evidence_removed_at')->nullable();
                $table->index(['evidence_removed_at', 'reviewed_at'], $table->getTable().'_retention');
            });
        }
        Schema::table('challenge_participants', fn (Blueprint $table) => $table->index(['user_id', 'status', 'challenge_id'], 'participant_member_status'));
        Schema::table('point_transactions', fn (Blueprint $table) => $table->index(['user_id', 'activity_date', 'type'], 'points_member_day'));
        Schema::table('activity_submissions', fn (Blueprint $table) => $table->index(['user_id', 'health_activity_id', 'status', 'submitted_at'], 'activity_member_period'));
        Schema::table('point_wallets', fn (Blueprint $table) => $table->index('lifetime_earned_points', 'wallet_rank'));
    }

    public function down(): void
    {
        throw_if(DB::table('evidence_file_deletions')->exists() || DB::table('account_deletion_requests')->exists(), 'Preserve privacy records before rollback.');
        Schema::table('point_wallets', fn (Blueprint $table) => $table->dropIndex('wallet_rank'));
        Schema::table('activity_submissions', fn (Blueprint $table) => $table->dropIndex('activity_member_period'));
        Schema::table('point_transactions', fn (Blueprint $table) => $table->dropIndex('points_member_day'));
        Schema::table('challenge_participants', fn (Blueprint $table) => $table->dropIndex('participant_member_status'));
        foreach (['step_evidences', 'activity_submissions'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropIndex($table->getTable().'_retention');
                $table->dropColumn('evidence_removed_at');
            });
        }
        Schema::dropIfExists('account_deletion_requests');
        Schema::dropIfExists('evidence_file_deletions');
    }
};
