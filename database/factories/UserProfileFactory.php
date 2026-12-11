<?php

namespace Database\Factories;

use App\Models\User;
use App\Models\UserProfile;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<UserProfile>
 */
class UserProfileFactory extends Factory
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
            'preferred_name' => fake()->firstName(),
            'avatar_path' => null,
            'phone' => null,
            'locale' => 'th',
            'show_real_name_on_leaderboard' => false,
            'leaderboard_opt_in' => true,
            'notification_preferences' => [
                'in_app' => true,
                'web_push' => false,
            ],
            'metadata' => null,
        ];
    }
}
