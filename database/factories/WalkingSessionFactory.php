<?php

namespace Database\Factories;

use App\Models\User;
use App\Models\WalkingSession;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<WalkingSession>
 */
class WalkingSessionFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'client_session_id' => (string) Str::uuid(),
            'status' => 'completed',
            'started_at' => now()->subMinutes(20),
            'ended_at' => now(),
            'active_seconds' => 1_080,
            'estimated_steps' => 2_400,
            'distance_meters' => 1_800,
            'estimated_calories' => 96,
            'is_estimate' => true,
            'sensor_summary' => [
                'algorithm_version' => '1.0.0',
                'sample_count' => 21_600,
                'detected_peaks' => 2_400,
                'permission_state' => 'granted',
                'automatically_paused_count' => 0,
            ],
            'synced_at' => now(),
        ];
    }
}
