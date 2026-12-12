<?php

namespace App\Services\Ai;

use Illuminate\Support\Facades\DB;

final class AiUsage
{
    public function today(): string
    {
        return now(config('wellpoint.display_timezone'))->toDateString();
    }

    public function reserve(string $day, string $feature, ?int $userId, int $tokens): ?int
    {
        return DB::transaction(function () use ($day, $feature, $userId, $tokens): ?int {
            DB::table('ai_usage_days')->insertOrIgnore(['day' => $day]);
            // Serialize the check and increment across workers, then release before HTTP.
            $budget = DB::table('ai_usage_days')->where('day', $day);
            $current = (clone $budget)->lockForUpdate()->firstOrFail();
            if ($current->requests >= config('ai.daily_requests') || $current->tokens + $tokens > config('ai.daily_tokens')) {
                return null;
            }
            $budget->update(['requests' => $current->requests + 1, 'tokens' => $current->tokens + $tokens]);

            return DB::table('ai_usage_logs')->insertGetId([
                'day' => $day, 'feature' => $feature, 'user_id' => $userId,
                'status' => 'pending', 'budget_tokens' => $tokens, 'created_at' => now(),
            ]);
        }, 3);
    }

    public function finish(int $id, AiResult $result, int $duration): void
    {
        DB::transaction(function () use ($id, $result, $duration): void {
            $row = DB::table('ai_usage_logs')->where('id', $id)->where('status', 'pending')->lockForUpdate()->firstOrFail();
            // Keep the reservation if a provider omitted usage or the request timed out.
            $tokens = $result->tokens ?? $row->budget_tokens;
            DB::table('ai_usage_days')->where('day', $row->day)->increment('tokens', $tokens - $row->budget_tokens);
            DB::table('ai_usage_logs')->where('id', $id)->update([
                'status' => $result->status, 'http_status' => $result->httpStatus,
                'duration_ms' => $duration, 'reported_tokens' => $result->tokens, 'budget_tokens' => $tokens,
            ]);
        }, 3);
    }

    public function cached(string $feature, int $userId): void
    {
        DB::table('ai_usage_logs')->insert([
            'day' => $this->today(), 'feature' => $feature, 'user_id' => $userId,
            'status' => 'cached', 'created_at' => now(),
        ]);
    }

    /** @return array{day:string,requests:int,tokens:int,cached:int,reported:int,failed:int} */
    public function summary(): array
    {
        $day = $this->today();
        $budget = DB::table('ai_usage_days')->where('day', $day)->first();
        $logs = DB::table('ai_usage_logs')->where('day', $day);

        return [
            'day' => $day,
            'requests' => (int) ($budget->requests ?? 0),
            'tokens' => (int) ($budget->tokens ?? 0),
            'cached' => (clone $logs)->where('status', 'cached')->count(),
            'reported' => (int) $logs->sum('reported_tokens'),
            'failed' => $logs->whereNotIn('status', ['success', 'cached', 'pending'])->count(),
        ];
    }
}
