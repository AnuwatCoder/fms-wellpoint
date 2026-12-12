<?php

namespace App\Services;

use App\Enums\RiskLevel;
use App\Enums\StepEvidenceStatus;
use App\Models\PointTransaction;
use App\Models\StepEvidence;
use App\Models\StepRecord;
use Carbon\CarbonImmutable;

class AdminMetrics
{
    /** @return array<string, int> */
    public function summary(): array
    {
        $start = CarbonImmutable::now((string) config('wellpoint.display_timezone'))->startOfDay();
        $today = $start->toDateString();

        return [
            'pending' => StepEvidence::query()->where('status', StepEvidenceStatus::Pending->value)->count(),
            'highRisk' => StepEvidence::query()
                ->where('status', StepEvidenceStatus::Pending->value)
                ->where('risk_level', RiskLevel::High->value)
                ->count(),
            'approvedToday' => StepEvidence::query()
                ->where('status', StepEvidenceStatus::Approved->value)
                ->where('reviewed_at', '>=', $start->utc())
                ->where('reviewed_at', '<', $start->addDay()->utc())
                ->count(),
            'activeMembers' => StepRecord::query()->whereDate('activity_date', $today)->distinct()->count('user_id'),
            'pointsToday' => (int) PointTransaction::query()->whereDate('activity_date', $today)->whereIn('type', ['earn', 'adjustment', 'bonus'])->sum('amount'),
        ];
    }
}
