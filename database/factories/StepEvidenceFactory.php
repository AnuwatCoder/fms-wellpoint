<?php

namespace Database\Factories;

use App\Enums\RiskLevel;
use App\Enums\StepEvidenceStatus;
use App\Models\StepEvidence;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<StepEvidence>
 */
class StepEvidenceFactory extends Factory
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
            'provider' => 'apple_health',
            'evidence_date' => today(),
            'file_path' => 'step-evidences/testing/evidence.jpg',
            'original_name' => 'evidence.jpg',
            'mime_type' => 'image/jpeg',
            'file_size' => 100_000,
            'image_width' => 1080,
            'image_height' => 1920,
            'file_sha256' => fake()->unique()->sha256(),
            'perceptual_hash' => fake()->unique()->regexify('[a-f0-9]{16}'),
            'ocr_steps' => 7000,
            'ocr_date' => today(),
            'ocr_confidence' => 0.9500,
            'ocr_payload' => ['processed_in_browser' => true],
            'confirmed_steps' => 7000,
            'status' => StepEvidenceStatus::Pending,
            'risk_level' => RiskLevel::Low,
            'risk_score' => 0,
        ];
    }

    public function approved(): static
    {
        return $this->state(fn (): array => [
            'status' => StepEvidenceStatus::Approved,
            'reviewed_by' => User::factory(),
            'reviewed_at' => now(),
        ]);
    }
}
