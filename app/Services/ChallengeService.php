<?php

namespace App\Services;

use App\Enums\PointTransactionType;
use App\Models\ActivitySubmission;
use App\Models\Badge;
use App\Models\Challenge;
use App\Models\ChallengeParticipant;
use App\Models\ChallengeProgress;
use App\Models\PointTransaction;
use App\Models\User;
use App\Models\UserBadge;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class ChallengeService
{
    public const METRICS = ['verified_steps' => 'ก้าวที่ยืนยันแล้ว', 'wellpoints' => 'คะแนนจากการเดินและกิจกรรม', 'activity_count' => 'กิจกรรมที่ผ่านการตรวจสอบ', 'streak_days' => 'วันเดินต่อเนื่อง'];

    public const SCOPES = ['individual' => 'บุคคล', 'team' => 'ทีม', 'department' => 'หน่วยงาน'];

    public function __construct(private PointLedger $ledger, private ProjectNotice $notice) {}

    public function join(User $actor, int $id, ?string $team): void
    {
        Gate::forUser($actor)->authorize('challenges.join');
        DB::transaction(function () use ($actor, $id, $team): void {
            $user = User::query()->lockForUpdate()->findOrFail($actor->id);
            $challenge = Challenge::query()->lockForUpdate()->findOrFail($id);
            if ($challenge->status !== 'published' || now()->lt($challenge->starts_at) || now()->gt($challenge->ends_at)) {
                throw ValidationException::withMessages(['challenge' => 'ภารกิจนี้ยังไม่เปิดหรือสิ้นสุดแล้ว']);
            }
            if ($challenge->scope_type === 'department' && ! $user->department_id) {
                throw ValidationException::withMessages(['challenge' => 'กรุณาติดต่อผู้ดูแลเพื่อระบุหน่วยงานก่อนเข้าร่วม']);
            }
            if ($challenge->scope_type === 'team' && blank($team)) {
                throw ValidationException::withMessages(['team' => 'กรุณาระบุชื่อทีม']);
            }
            ChallengeParticipant::query()->firstOrCreate(['challenge_id' => $id, 'user_id' => $user->id], [
                'joined_at' => now(), 'status' => 'joined',
                'department_id' => $challenge->scope_type === 'department' ? $user->department_id : null,
                'team_name' => $challenge->scope_type === 'team' ? trim((string) $team) : null,
            ]);
            $this->refresh($user->id);
        }, 3);
    }

    public function refresh(int $userId): void
    {
        DB::transaction(function () use ($userId): void {
            User::query()->lockForUpdate()->findOrFail($userId);
            $participants = ChallengeParticipant::query()->where('user_id', $userId)->where('status', 'joined')
                ->with(['challenge' => fn ($query) => $query->sharedLock()])->orderBy('challenge_id')->lockForUpdate()->get();

            foreach ($participants as $participant) {
                $challenge = $participant->challenge;
                if (! $challenge || $challenge->target_value < 1 || $challenge->status !== 'published' || $challenge->starts_at->isFuture()) {
                    continue;
                }
                $members = [$userId];
                if ($challenge->scope_type !== 'individual') {
                    $field = $challenge->scope_type === 'team' ? 'team_name' : 'department_id';
                    if (blank($participant->{$field})) {
                        continue;
                    }
                    $members = ChallengeParticipant::query()->where('challenge_id', $challenge->id)
                        ->where('status', '!=', 'withdrawn')->where($field, $participant->{$field})->pluck('user_id')->all();
                }
                $value = $this->value($challenge->metric, $members, $challenge);
                $date = $challenge->starts_at->setTimezone(config('wellpoint.display_timezone'))->toDateString();
                ChallengeProgress::query()->updateOrCreate(['challenge_participant_id' => $participant->id, 'period_start' => $date], [
                    'current_value' => $value, 'progress_percent' => min(100, floor($value * 10000 / $challenge->target_value) / 100),
                    'calculated_at' => now(),
                ]);
                if ($value < $challenge->target_value) {
                    continue;
                }
                $participant->update(['status' => 'completed', 'completed_at' => now()]);
                if ($challenge->bonus_points > 0) {
                    $this->ledger->post($userId, $participant, PointTransactionType::Bonus, $challenge->bonus_points,
                        now(config('wellpoint.display_timezone'))->toDateString());
                }
                $this->notice->send($userId, 'achievements', "สำเร็จภารกิจ {$challenge->name} รับ {$challenge->bonus_points} WellPoint");
            }

            $this->awardBadges($userId);
        }, 3);
    }

    private function awardBadges(int $userId): void
    {
        $earned = UserBadge::query()->where('user_id', $userId)->select('badge_id');
        $totals = [];
        foreach (Badge::query()->where('is_active', true)->whereNotIn('id', $earned)->get() as $badge) {
            $metric = $badge->rule_configuration['metric'] ?? '';
            $target = (int) ($badge->rule_configuration['target'] ?? 0);
            if ($target < 1 || ! isset(self::METRICS[$metric]) && $metric !== 'completed_challenges') {
                continue;
            }
            $totals[$metric] ??= $this->value($metric, [$userId]);
            if ($totals[$metric] < $target) {
                continue;
            }
            UserBadge::query()->create(['user_id' => $userId, 'badge_id' => $badge->id, 'awarded_at' => now(),
                'award_data' => ['metric' => $metric, 'value' => $totals[$metric], 'target' => $target]]);
            $this->notice->send($userId, 'achievements', "ได้รับเหรียญ {$badge->name}");
        }
    }

    /** @param array<int, int> $users */
    private function value(string $metric, array $users, ?Challenge $challenge = null): int
    {
        $zone = config('wellpoint.display_timezone');
        $from = $challenge?->starts_at->setTimezone($zone)->toDateString();
        $to = ($challenge ? $challenge->ends_at->min(CarbonImmutable::now()) : CarbonImmutable::now())->setTimezone($zone)->toDateString();
        if ($metric === 'completed_challenges') {
            return ChallengeParticipant::query()->whereIn('user_id', $users)->where('status', 'completed')->count();
        }
        if ($metric === 'activity_count') {
            $query = ActivitySubmission::query()->whereIn('user_id', $users)->where('status', 'approved');
            if ($challenge) {
                $query->whereBetween('submitted_at', [$challenge->starts_at, $challenge->ends_at]);
            }

            return $query->count();
        }
        if ($metric === 'wellpoints') {
            $points = PointTransaction::query()->whereIn('user_id', $users)->whereIn('type', ['earn', 'adjustment'])->whereDate('activity_date', '<=', $to);
            if ($from) {
                $points->whereDate('activity_date', '>=', $from);
            }

            return max(0, (int) $points->sum('amount'));
        }
        $steps = DB::table('step_records')->whereIn('user_id', $users)->where('verified_steps', '>', 0)->whereDate('activity_date', '<=', $to);
        if ($from) {
            $steps->whereDate('activity_date', '>=', $from);
        }
        if ($metric === 'verified_steps') {
            return (int) $steps->sum('verified_steps');
        }

        $best = $run = 0;
        $previous = null;
        foreach ($steps->distinct()->orderBy('activity_date')->pluck('activity_date') as $day) {
            $current = CarbonImmutable::parse($day, $zone)->startOfDay();
            $run = $previous?->addDay()->equalTo($current) ? $run + 1 : 1;
            $best = max($best, $run);
            $previous = $current;
        }

        return $best;
    }
}
