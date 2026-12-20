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
            ->get(['id', 'activity_date', 'verified_steps', 'verified_at']);

        $summary = WalkingSummary::fromRecords($user, $records, $today);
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

        return [
            'walkingSummary' => $summary,
            'unread' => $user->unreadNotifications()->count(),
            'todaySteps' => $summary->todaySteps,
            'dailyGoal' => $summary->goal,
            'goalPercent' => min(100, (int) round(($summary->todaySteps / $summary->goal) * 100)),
            'todayPoints' => $todayPoints,
            'availablePoints' => $wallet->available_points ?? 0,
            'lifetimePoints' => $wallet->lifetime_earned_points ?? 0,
            'rank' => $this->rankForUser($user, $wallet),
            'streak' => $this->streak($records, $today),
            'pendingEvidenceCount' => $pendingEvidenceCount,
            'latestEvidences' => $latestEvidences,
            'chart' => [
                'labels' => array_map(fn (int $i) => $start->addDays($i)->format('d/m'), array_keys($summary->days)),
                'values' => $summary->days,
            ],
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
            ->whereNotNull('users.approved_at')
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
}
