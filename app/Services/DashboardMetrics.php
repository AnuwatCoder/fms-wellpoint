<?php

namespace App\Services;

use App\Enums\PointTransactionType;
use App\Models\PointTransaction;
use App\Models\PointWallet;
use App\Models\StepEvidence;
use App\Models\StepRecord;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

class DashboardMetrics
{
    /** @return array<string, mixed> */
    public function forUser(User $user): array
    {
        $timezone = (string) config('wellpoint.display_timezone', 'Asia/Bangkok');
        $today = CarbonImmutable::now($timezone)->startOfDay();
        $start = $today->subDays(29);

        $records = StepRecord::query()
            ->where('user_id', $user->id)
            ->whereDate('activity_date', '>=', $start->toDateString())
            ->whereDate('activity_date', '<=', $today->toDateString())
            ->orderBy('activity_date')
            ->get(['id', 'activity_date', 'verified_steps']);

        $recordByDate = $records->keyBy(fn (StepRecord $record): string => $record->activity_date->toDateString());
        $todayRecord = $records->first(
            fn (StepRecord $record): bool => $record->activity_date->toDateString() === $today->toDateString(),
        );
        $wallet = PointWallet::query()->whereBelongsTo($user)->first();

        $todayPoints = (int) PointTransaction::query()
            ->whereBelongsTo($user)
            ->whereDate('activity_date', $today->toDateString())
            ->whereIn('type', [
                PointTransactionType::Earn->value,
                PointTransactionType::Adjustment->value,
                PointTransactionType::Bonus->value,
            ])
            ->sum('amount');

        $pendingEvidenceCount = StepEvidence::query()
            ->whereBelongsTo($user)
            ->where('status', 'pending')
            ->count();

        $latestEvidences = StepEvidence::query()
            ->whereBelongsTo($user)
            ->latest('created_at')
            ->latest('id')
            ->limit(5)
            ->get(['id', 'evidence_date', 'confirmed_steps', 'status', 'risk_level', 'created_at']);

        $dailyGoal = max(1, $user->daily_step_goal);
        $todaySteps = $todayRecord->verified_steps ?? 0;

        return [
            'todaySteps' => $todaySteps,
            'dailyGoal' => $dailyGoal,
            'goalPercent' => min(100, (int) round(($todaySteps / $dailyGoal) * 100)),
            'todayPoints' => $todayPoints,
            'availablePoints' => $wallet->available_points ?? 0,
            'lifetimePoints' => $wallet->lifetime_earned_points ?? 0,
            'rank' => $this->rankForUser($user, $wallet),
            'streak' => $this->streak($records, $today),
            'pendingEvidenceCount' => $pendingEvidenceCount,
            'latestEvidences' => $latestEvidences,
            'chart' => $this->chart($recordByDate, $start, $today),
        ];
    }

    private function rankForUser(User $user, ?PointWallet $wallet): ?int
    {
        $profile = $user->profile()->first(['leaderboard_opt_in']);

        if ($wallet === null || ! ($profile->leaderboard_opt_in ?? false)) {
            return null;
        }

        return PointWallet::query()
            ->join('user_profiles', 'user_profiles.user_id', '=', 'point_wallets.user_id')
            ->join('users', 'users.id', '=', 'point_wallets.user_id')
            ->where('user_profiles.leaderboard_opt_in', true)
            ->where('users.status', 'active')
            ->where('point_wallets.lifetime_earned_points', '>', $wallet->lifetime_earned_points)
            ->count() + 1;
    }

    /** @param Collection<int, StepRecord> $records */
    private function streak(Collection $records, CarbonImmutable $today): int
    {
        $activeDates = $records
            ->where('verified_steps', '>', 0)
            ->pluck('activity_date')
            ->map(fn ($date): string => $date->toDateString())
            ->flip();

        $cursor = $activeDates->has($today->toDateString()) ? $today : $today->subDay();
        $streak = 0;

        while ($activeDates->has($cursor->toDateString())) {
            $streak++;
            $cursor = $cursor->subDay();
        }

        return $streak;
    }

    /**
     * @param  Collection<string, StepRecord>  $recordByDate
     * @return array{labels: list<string>, values: list<int>}
     */
    private function chart(Collection $recordByDate, CarbonImmutable $start, CarbonImmutable $today): array
    {
        $labels = [];
        $values = [];

        for ($date = $start; $date->lessThanOrEqualTo($today); $date = $date->addDay()) {
            $labels[] = $date->format('d/m');
            $values[] = $recordByDate->get($date->toDateString())->verified_steps ?? 0;
        }

        return ['labels' => $labels, 'values' => $values];
    }
}
