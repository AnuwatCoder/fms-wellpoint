<?php

namespace App\Services;

use App\Models\ActivitySubmission;
use App\Models\Challenge;
use App\Models\ChallengeParticipant;
use App\Models\User;
use Carbon\CarbonImmutable;

final class MemberRecommendations
{
    /** @return list<array{kind:string,name:string,reason:string,url:string}> */
    public function forUser(User $member, WalkingSummary $summary): array
    {
        $items = [];
        if ($member->can('activities.view') && $member->can('activities.submit')) {
            $items[] = $this->activity($member, $summary);
        }
        if ($member->can('challenges.view') && $member->can('challenges.join')) {
            $items[] = $this->challenge($member, $summary);
        }

        return array_values(array_filter($items));
    }

    /** @return array{kind:string,name:string,reason:string,url:string}|null */
    private function activity(User $member, WalkingSummary $summary): ?array
    {
        $today = CarbonImmutable::today(config('wellpoint.display_timezone'));
        $open = ActivityService::openActivities();
        $history = ActivitySubmission::query()->where('user_id', $member->id)
            ->whereIn('health_activity_id', (clone $open)->select('id'))
            ->whereIn('status', ['pending', 'approved'])
            ->get(['health_activity_id', 'submitted_at', 'submission_data', 'status'])
            ->groupBy('health_activity_id');

        $activities = $open->orderByRaw("CASE evidence_type WHEN 'step_count' THEN 0 WHEN 'manual_check_in' THEN 1 ELSE 2 END")
            ->orderBy('id')->get();
        foreach ($activities as $activity) {
            $stepBased = $activity->evidence_type === 'step_count';
            $minimum = max(1, (int) ($activity->configuration['minimum_steps'] ?? 1));
            if ($stepBased && $summary->todaySteps < $minimum) {
                continue;
            }
            $previous = $history->get($activity->id);
            if ($previous) {
                $since = ActivityService::periodStart($activity->frequency, $today);
                if ($activity->frequency !== 'unlimited' && (! $since || $previous->contains(
                    fn (ActivitySubmission $entry) => $entry->submitted_at->gte($since)
                ))) {
                    continue;
                }
                if ($activity->maximum_points !== null && $previous->sum(
                    fn (ActivitySubmission $entry) => (int) ($entry->submission_data['points'] ?? 0)
                ) >= $activity->maximum_points) {
                    continue;
                }
            }

            return [
                'kind' => 'activity', 'name' => $activity->name,
                'reason' => $stepBased
                    ? 'ก้าวที่ยืนยันวันนี้ถึงเกณฑ์ '.number_format($minimum).' ก้าวแล้ว'
                    : 'เปิดรับอยู่ · '.ActivityService::MODES[$activity->evidence_type],
                'url' => route('activities.index', ['focus' => $activity->id]).'#activity-'.$activity->id,
            ];
        }

        return null;
    }

    /** @return array{kind:string,name:string,reason:string,url:string}|null */
    private function challenge(User $member, WalkingSummary $summary): ?array
    {
        $preferred = match (true) {
            $summary->recordedWeek < 3 => 'activity_count',
            $summary->goalDays >= 4 => 'streak_days',
            default => 'verified_steps',
        };
        $challenge = Challenge::query()->where('status', 'published')->where('starts_at', '<=', now())->where('ends_at', '>=', now())
            ->whereNotIn('id', ChallengeParticipant::query()->select('challenge_id')->where('user_id', $member->id))
            ->when(! $member->department_id, fn ($q) => $q->where('scope_type', '!=', 'department'))
            ->orderByRaw('CASE WHEN metric = ? THEN 0 ELSE 1 END', [$preferred])
            ->orderBy('ends_at')->orderBy('id')->first();
        if (! $challenge) {
            return null;
        }

        return [
            'kind' => 'challenge', 'name' => $challenge->name,
            'reason' => ChallengeService::SCOPES[$challenge->scope_type].' · '.ChallengeService::METRICS[$challenge->metric].' '.number_format($challenge->target_value),
            'url' => route('challenges.index', ['focus' => $challenge->id]).'#challenge-'.$challenge->id,
        ];
    }
}
