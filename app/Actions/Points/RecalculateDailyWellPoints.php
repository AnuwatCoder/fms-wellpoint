<?php

namespace App\Actions\Points;

use App\Enums\PointTransactionType;
use App\Models\PointRule;
use App\Models\PointTransaction;
use App\Models\StepRecord;
use App\Models\User;
use App\Services\ChallengeService;
use App\Services\PointLedger;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;

class RecalculateDailyWellPoints
{
    public function __construct(private PointLedger $ledger, private ChallengeService $challenges) {}

    public function handle(StepRecord $stepRecord): ?PointTransaction
    {
        return DB::transaction(function () use ($stepRecord): ?PointTransaction {
            User::query()->whereKey($stepRecord->user_id)->lockForUpdate()->firstOrFail();

            $lockedStepRecord = StepRecord::query()
                ->whereKey($stepRecord->id)
                ->lockForUpdate()
                ->firstOrFail();

            $transaction = $this->recalculate($lockedStepRecord);
            $this->challenges->refresh($lockedStepRecord->user_id);

            return $transaction;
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
            ->orderBy('id')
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

        return $this->ledger->post(
            $stepRecord->user_id,
            $stepRecord,
            $alreadyAwarded === 0 ? PointTransactionType::Earn : PointTransactionType::Adjustment,
            $delta,
            $stepRecord->activity_date->toDateString(),
            [
                'verified_steps' => $stepRecord->verified_steps,
                'point_rule_id' => $rule?->id,
                'desired_points' => $desiredPoints,
                'previously_awarded' => $alreadyAwarded,
            ],
            $idempotencyKey,
        );
    }
}
