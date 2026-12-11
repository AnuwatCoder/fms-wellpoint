<?php

namespace App\Actions\Points;

use App\Enums\PointTransactionType;
use App\Models\PointRule;
use App\Models\PointTransaction;
use App\Models\PointWallet;
use App\Models\StepRecord;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;

class RecalculateDailyWellPoints
{
    public function handle(StepRecord $stepRecord): ?PointTransaction
    {
        return DB::transaction(function () use ($stepRecord): ?PointTransaction {
            User::query()->whereKey($stepRecord->user_id)->lockForUpdate()->firstOrFail();

            $lockedStepRecord = StepRecord::query()
                ->whereKey($stepRecord->id)
                ->lockForUpdate()
                ->firstOrFail();

            return $this->recalculate($lockedStepRecord);
        }, attempts: 3);
    }

    private function recalculate(StepRecord $stepRecord): ?PointTransaction
    {
        $rule = PointRule::query()
            ->where('rule_type', 'step_tier')
            ->where('is_active', true)
            ->whereDate('effective_from', '<=', $stepRecord->activity_date)
            ->where(function ($query) use ($stepRecord): void {
                $query->whereNull('effective_until')
                    ->orWhereDate('effective_until', '>=', $stepRecord->activity_date);
            })
            ->where('minimum_value', '<=', $stepRecord->verified_steps)
            ->where(function ($query) use ($stepRecord): void {
                $query->whereNull('maximum_value')
                    ->orWhere('maximum_value', '>=', $stepRecord->verified_steps);
            })
            ->orderByDesc('minimum_value')
            ->orderBy('priority')
            ->first();

        $desiredPoints = $rule === null
            ? 0
            : min($rule->points, $rule->daily_cap ?? $rule->points);

        $alreadyAwarded = (int) PointTransaction::query()
            ->where('source_type', $stepRecord->getMorphClass())
            ->where('source_id', $stepRecord->id)
            ->whereIn('type', [PointTransactionType::Earn, PointTransactionType::Adjustment])
            ->sum('amount');

        $delta = $desiredPoints - $alreadyAwarded;

        if ($delta <= 0) {
            return null;
        }

        $idempotencyKey = Uuid::uuid5(
            Uuid::NAMESPACE_URL,
            "fms-wellpoint:step-record:{$stepRecord->id}:points:{$desiredPoints}",
        )->toString();

        $existing = PointTransaction::query()
            ->where('idempotency_key', $idempotencyKey)
            ->first();

        if ($existing !== null) {
            return $existing;
        }

        PointWallet::query()->firstOrCreate(
            ['user_id' => $stepRecord->user_id],
            [
                'available_points' => 0,
                'lifetime_earned_points' => 0,
                'redeemed_points' => 0,
                'expired_points' => 0,
                'version' => 0,
            ],
        );

        $wallet = PointWallet::query()
            ->where('user_id', $stepRecord->user_id)
            ->lockForUpdate()
            ->firstOrFail();

        $wallet->update([
            'available_points' => $wallet->available_points + $delta,
            'lifetime_earned_points' => $wallet->lifetime_earned_points + $delta,
            'version' => $wallet->version + 1,
        ]);

        return PointTransaction::query()->create([
            'point_wallet_id' => $wallet->id,
            'user_id' => $stepRecord->user_id,
            'type' => $alreadyAwarded === 0
                ? PointTransactionType::Earn
                : PointTransactionType::Adjustment,
            'amount' => $delta,
            'balance_after' => $wallet->available_points,
            'idempotency_key' => $idempotencyKey,
            'source_type' => $stepRecord->getMorphClass(),
            'source_id' => $stepRecord->id,
            'activity_date' => $stepRecord->activity_date,
            'effective_at' => now(),
            'metadata' => [
                'verified_steps' => $stepRecord->verified_steps,
                'point_rule_id' => $rule?->id,
                'desired_points' => $desiredPoints,
                'previously_awarded' => $alreadyAwarded,
            ],
        ]);
    }
}
