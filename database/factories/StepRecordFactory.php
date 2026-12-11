<?php

namespace Database\Factories;

use App\Models\StepRecord;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<StepRecord>
 */
class StepRecordFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'activity_date' => today(),
            'total_steps' => 7000,
            'verified_steps' => 7000,
            'source_strategy' => 'maximum_verified',
            'source_summary' => ['evidence_ids' => []],
            'verified_at' => now(),
        ];
    }
}
