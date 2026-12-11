<?php

namespace Database\Factories;

use App\Enums\PointTransactionType;
use App\Models\PointTransaction;
use App\Models\PointWallet;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<PointTransaction>
 */
class PointTransactionFactory extends Factory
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
            'point_wallet_id' => fn (array $attributes): int => PointWallet::factory()->create([
                'user_id' => $attributes['user_id'],
            ])->id,
            'type' => PointTransactionType::Earn,
            'amount' => 3,
            'balance_after' => 3,
            'idempotency_key' => Str::uuid(),
            'activity_date' => today(),
            'effective_at' => now(),
            'metadata' => [],
        ];
    }
}
