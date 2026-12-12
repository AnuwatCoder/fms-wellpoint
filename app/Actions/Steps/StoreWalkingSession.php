<?php

namespace App\Actions\Steps;

use App\Models\AuditLog;
use App\Models\User;
use App\Models\WalkingSession;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class StoreWalkingSession
{
    /**
     * @param  array{
     *     client_session_id: string,
     *     started_at: string,
     *     ended_at: string,
     *     active_seconds: int,
     *     estimated_steps: int,
     *     sensor_summary: array{
     *         algorithm_version: string,
     *         sample_count: int,
     *         detected_peaks: int,
     *         permission_state: string,
     *         automatically_paused_count: int
     *     }
     * }  $data
     */
    public function handle(User $user, array $data): WalkingSession
    {
        return DB::transaction(function () use ($user, $data): WalkingSession {
            $estimatedSteps = $data['estimated_steps'];
            $walkingSession = WalkingSession::query()->firstOrCreate(
                ['client_session_id' => $data['client_session_id']],
                [
                    'user_id' => $user->id,
                    'status' => 'completed',
                    'started_at' => $data['started_at'],
                    'ended_at' => $data['ended_at'],
                    'active_seconds' => $data['active_seconds'],
                    'estimated_steps' => $estimatedSteps,
                    'distance_meters' => (int) round($estimatedSteps * (float) config('wellpoint.walking.stride_meters')),
                    'estimated_calories' => round($estimatedSteps * (float) config('wellpoint.walking.calories_per_step'), 2),
                    'is_estimate' => true,
                    'sensor_summary' => Arr::only($data['sensor_summary'], [
                        'algorithm_version',
                        'sample_count',
                        'detected_peaks',
                        'permission_state',
                        'automatically_paused_count',
                    ]),
                    'synced_at' => now(),
                ],
            );

            if ($walkingSession->user_id !== $user->id) {
                throw ValidationException::withMessages([
                    'client_session_id' => __('ไม่สามารถซิงก์เซสชันนี้ได้ กรุณาเริ่มเซสชันใหม่'),
                ]);
            }

            if ($walkingSession->wasRecentlyCreated) {
                AuditLog::query()->create([
                    'user_id' => $user->id,
                    'auditable_type' => $walkingSession->getMorphClass(),
                    'auditable_id' => $walkingSession->id,
                    'event' => 'walking_session.synced',
                    'new_values' => [
                        'estimated_steps' => $walkingSession->estimated_steps,
                        'active_seconds' => $walkingSession->active_seconds,
                        'is_estimate' => true,
                    ],
                    'ip_address' => request()->ip(),
                    'user_agent' => Str::limit((string) request()->userAgent(), 1000, ''),
                    'request_id' => request()->attributes->get('wellpoint_request_id') ?? Str::uuid(),
                ]);
            }

            return $walkingSession;
        });
    }
}
