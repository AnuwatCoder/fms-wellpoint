<?php

namespace Database\Factories;

use App\Models\ConsentRecord;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ConsentRecord>
 */
class ConsentRecordFactory extends Factory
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
            'consent_type' => 'privacy_notice',
            'document_version' => '1.0',
            'is_granted' => true,
            'document_sha256' => hash('sha256', 'privacy-notice-v1.0'),
            'ip_address' => fake()->ipv4(),
            'granted_at' => now(),
            'revoked_at' => null,
            'metadata' => null,
        ];
    }
}
