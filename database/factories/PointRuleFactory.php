<?php

namespace Database\Factories;

use App\Models\PointRule;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PointRule>
 */
class PointRuleFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->sentence(3),
            'rule_type' => 'step_tier',
            'minimum_value' => 3000,
            'maximum_value' => 4999,
            'points' => 1,
            'daily_cap' => 5,
            'priority' => 100,
            'effective_from' => '2027-01-01',
            'effective_until' => '2027-12-31',
            'is_active' => true,
            'configuration' => null,
        ];
    }
}
