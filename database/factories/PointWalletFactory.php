<?php

namespace Database\Factories;

use App\Models\PointWallet;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PointWallet>
 */
class PointWalletFactory extends Factory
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
            'available_points' => 0,
            'lifetime_earned_points' => 0,
            'redeemed_points' => 0,
            'expired_points' => 0,
            'version' => 0,
        ];
    }
}
