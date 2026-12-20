<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class LeaderboardService
{
    public const CONSENT = 'ยินยอมให้แสดงนามแฝงและคะแนนของฉันในอันดับรายบุคคล และรวมคะแนนในอันดับหน่วยงาน';

    private function participants(): Builder
    {
        return DB::table('point_wallets')
            ->join('users', 'users.id', '=', 'point_wallets.user_id')
            ->join('user_profiles', 'user_profiles.user_id', '=', 'users.id')
            ->where('users.status', 'active')
            ->whereNotNull('users.approved_at')
            ->where('user_profiles.leaderboard_opt_in', true);
    }

    /** @return Collection<int, object{rank: int, display_name: non-empty-string, points: int}&\stdClass> */
    public function individuals(int $limit = 100): Collection
    {
        $appKey = (string) config('app.key');

        return $this->participants()
            ->orderByDesc('point_wallets.lifetime_earned_points')
            ->orderBy('users.id')
            ->limit($limit)
            ->get([
                'users.id',
                'user_profiles.leaderboard_alias',
                'point_wallets.lifetime_earned_points',
            ])
            ->values()
            ->map(function (object $row, int $index) use ($appKey): object {
                $alias = trim((string) $row->leaderboard_alias);
                if ($alias === '') {
                    $alias = 'สมาชิก '.Str::upper(substr(hash_hmac('sha256', (string) $row->id, $appKey), 0, 6));
                }

                return (object) [
                    'rank' => $index + 1,
                    'display_name' => $alias,
                    'points' => (int) $row->lifetime_earned_points,
                ];
            });
    }

    /** @return Collection<int, object{rank: int, name: string, points: int, members: int}&\stdClass> */
    public function departments(int $limit = 50): Collection
    {
        return $this->participants()
            ->join('departments', 'departments.id', '=', 'users.department_id')
            ->where('departments.is_active', true)
            ->whereNull('departments.deleted_at')
            ->groupBy('departments.id', 'departments.name')
            ->orderByDesc('points')
            ->orderBy('departments.id')
            ->limit($limit)
            ->get([
                'departments.name',
                DB::raw('SUM(point_wallets.lifetime_earned_points) as points'),
                DB::raw('COUNT(point_wallets.id) as members'),
            ])
            ->values()
            ->map(fn (object $row, int $index): object => (object) [
                'rank' => $index + 1,
                'name' => (string) $row->name,
                'points' => (int) $row->points,
                'members' => (int) $row->members,
            ]);
    }

    public function updatePrivacy(User $user, bool $optIn): void
    {
        DB::transaction(function () use ($user, $optIn): void {
            $member = User::query()->lockForUpdate()->findOrFail($user->id);
            $member->profile()->updateOrCreate([], [
                'leaderboard_opt_in' => $optIn,
                'show_real_name_on_leaderboard' => false,
                'locale' => 'th',
            ]);
            $member->consentRecords()->updateOrCreate([
                'consent_type' => 'leaderboard', 'document_version' => '1',
            ], [
                'document_sha256' => hash('sha256', self::CONSENT), 'is_granted' => $optIn,
                'granted_at' => $optIn ? now() : null, 'revoked_at' => $optIn ? null : now(),
            ]);
            ProjectAudit::record($member, $member, 'leaderboard.consent', ['granted' => $optIn]);
        });
    }
}
