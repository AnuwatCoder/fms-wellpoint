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
        Schema::create('point_rules', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->enum('rule_type', ['step_tier', 'activity', 'challenge', 'bonus']);
            $table->unsignedInteger('minimum_value')->default(0);
            $table->unsignedInteger('maximum_value')->nullable();
            $table->integer('points');
            $table->unsignedInteger('daily_cap')->nullable();
            $table->unsignedSmallInteger('priority')->default(100);
            $table->date('effective_from');
            $table->date('effective_until')->nullable();
            $table->boolean('is_active')->default(true);
            $table->jsonb('configuration')->nullable();
            $table->timestamps();

            $table->unique(['name', 'effective_from']);
            $table->index(['rule_type', 'is_active', 'effective_from']);
        });

        Schema::create('point_wallets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('available_points')->default(0);
            $table->unsignedBigInteger('lifetime_earned_points')->default(0);
            $table->unsignedBigInteger('redeemed_points')->default(0);
            $table->unsignedBigInteger('expired_points')->default(0);
            $table->unsignedBigInteger('version')->default(0);
            $table->timestamps();
        });

        Schema::create('point_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('point_wallet_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('reversed_transaction_id')->nullable()->constrained('point_transactions')->restrictOnDelete();
            $table->enum('type', ['earn', 'bonus', 'redeem', 'adjustment', 'reversal', 'expired']);
            $table->integer('amount');
            $table->unsignedBigInteger('balance_after');
            $table->uuid('idempotency_key')->unique();
            $table->nullableMorphs('source');
            $table->date('activity_date')->nullable();
            $table->timestamp('effective_at');
            $table->jsonb('metadata')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'effective_at']);
            $table->index(['type', 'activity_date']);
        });

        Schema::create('rewards', function (Blueprint $table) {
            $table->id();
            $table->string('sku', 80)->unique();
            $table->string('name');
            $table->text('description')->nullable();
            $table->string('image_path')->nullable();
            $table->unsignedInteger('points_cost');
            $table->unsignedInteger('stock_quantity');
            $table->boolean('is_active')->default(true);
            $table->timestamp('available_from')->nullable();
            $table->timestamp('available_until')->nullable();
            $table->jsonb('configuration')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['is_active', 'available_from', 'available_until']);
        });

        Schema::create('reward_redemptions', function (Blueprint $table) {
            $table->id();
            $table->uuid('redemption_code')->unique();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('reward_id')->constrained()->restrictOnDelete();
            $table->foreignId('point_transaction_id')->nullable()->unique()->constrained()->restrictOnDelete();
            $table->foreignId('processed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->uuid('idempotency_key')->unique();
            $table->unsignedInteger('points_spent');
            $table->unsignedInteger('quantity')->default(1);
            $table->enum('status', ['pending', 'approved', 'collected', 'cancelled', 'expired'])->default('pending');
            $table->char('qr_token_hash', 64)->nullable()->unique();
            $table->timestamp('redeemed_at');
            $table->timestamp('collected_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->jsonb('metadata')->nullable();
            $table->timestamps();

            $table->index(['status', 'redeemed_at']);
            $table->index(['user_id', 'redeemed_at']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE point_rules ADD CONSTRAINT point_rules_valid_range CHECK (maximum_value IS NULL OR maximum_value >= minimum_value)');
            DB::statement('ALTER TABLE point_rules ADD CONSTRAINT point_rules_valid_period CHECK (effective_until IS NULL OR effective_until >= effective_from)');
            DB::statement('ALTER TABLE point_transactions ADD CONSTRAINT point_transactions_nonzero_amount CHECK (amount <> 0)');
            DB::statement('ALTER TABLE rewards ADD CONSTRAINT rewards_positive_cost CHECK (points_cost > 0)');
            DB::statement('ALTER TABLE reward_redemptions ADD CONSTRAINT reward_redemptions_positive_values CHECK (points_spent > 0 AND quantity > 0)');
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('reward_redemptions');
        Schema::dropIfExists('rewards');
        Schema::dropIfExists('point_transactions');
        Schema::dropIfExists('point_wallets');
        Schema::dropIfExists('point_rules');
    }
};
