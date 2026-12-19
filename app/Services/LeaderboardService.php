<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class LeaderboardService
{
    /** @return Collection<int, object{rank: int, display_name: string, department_name: string|null, points: int}&\stdClass> */
    public function individuals(int $limit = 100): Collection
    {
        $appKey = (string) config('app.key');

        return DB::table('point_wallets')
            ->join('users', 'users.id', '=', 'point_wallets.user_id')
            ->join('user_profiles', 'user_profiles.user_id', '=', 'users.id')
            ->leftJoin('departments', 'departments.id', '=', 'users.department_id')
            ->where('users.status', 'active')
            ->where('user_profiles.leaderboard_opt_in', true)
            ->orderByDesc('point_wallets.lifetime_earned_points')
            ->orderBy('users.id')
            ->limit($limit)
            ->get([
                'users.id',
                'users.name',
                'user_profiles.preferred_name',
                'user_profiles.leaderboard_alias',
                'user_profiles.show_real_name_on_leaderboard',
                'departments.name as department_name',
                'point_wallets.lifetime_earned_points',
            ])
            ->values()
            ->map(function (object $row, int $index) use ($appKey): object {
                $displayName = $row->show_real_name_on_leaderboard
                    ? ($row->preferred_name ?: $row->name)
                    : ($row->leaderboard_alias ?? 'สมาชิก '.Str::upper(substr(hash_hmac('sha256', (string) $row->id, $appKey), 0, 6)));

                return (object) [
                    'rank' => $index + 1,
                    'display_name' => (string) $displayName,
                    'department_name' => $row->department_name === null ? null : (string) $row->department_name,
                    'points' => (int) $row->lifetime_earned_points,
                ];
            });
    }

    /** @return Collection<int, object{rank: int, name: string, points: int, members: int}&\stdClass> */
    public function departments(int $limit = 50): Collection
    {
        return DB::table('point_wallets')
            ->join('users', 'users.id', '=', 'point_wallets.user_id')
            ->join('user_profiles', 'user_profiles.user_id', '=', 'users.id')
            ->join('departments', 'departments.id', '=', 'users.department_id')
            ->where('users.status', 'active')
            ->where('departments.is_active', true)
            ->where('user_profiles.leaderboard_opt_in', true)
            ->groupBy('departments.id', 'departments.name')
            ->orderByDesc(DB::raw('SUM(point_wallets.lifetime_earned_points)'))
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

    public function updatePrivacy(User $user, bool $optIn, bool $showRealName): void
    {
        $user->profile()->updateOrCreate(
            ['user_id' => $user->id],
            [
                'leaderboard_opt_in' => $optIn,
                'show_real_name_on_leaderboard' => $optIn && $showRealName,
                'locale' => 'th',
            ],
        );
    }
}
