<?php

namespace Database\Seeders;

use App\Models\PointRule;
use Illuminate\Database\Seeder;

class PointRuleSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $tiers = [
            ['name' => 'เดิน 0-2,999 ก้าว', 'minimum_value' => 0, 'maximum_value' => 2999, 'points' => 0, 'priority' => 10],
            ['name' => 'เดิน 3,000-4,999 ก้าว', 'minimum_value' => 3000, 'maximum_value' => 4999, 'points' => 1, 'priority' => 20],
            ['name' => 'เดิน 5,000-6,999 ก้าว', 'minimum_value' => 5000, 'maximum_value' => 6999, 'points' => 2, 'priority' => 30],
            ['name' => 'เดิน 7,000-9,999 ก้าว', 'minimum_value' => 7000, 'maximum_value' => 9999, 'points' => 3, 'priority' => 40],
            ['name' => 'เดิน 10,000 ก้าวขึ้นไป', 'minimum_value' => 10000, 'maximum_value' => null, 'points' => 5, 'priority' => 50],
        ];

        foreach ($tiers as $tier) {
            PointRule::query()->updateOrCreate(
                [
                    'name' => $tier['name'],
                    'effective_from' => '2027-01-01',
                ],
                [
                    ...$tier,
                    'rule_type' => 'step_tier',
                    'daily_cap' => 5,
                    'effective_until' => '2027-12-31',
                    'is_active' => true,
                    'configuration' => ['timezone' => 'Asia/Bangkok'],
                ],
            );
        }
    }
}
