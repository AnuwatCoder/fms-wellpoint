<?php

namespace Tests\Feature;

use App\Models\PointRule;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class FoundationSchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_migrations_create_the_required_foundation_and_domain_tables(): void
    {
        $requiredTables = [
            'users',
            'departments',
            'roles',
            'permissions',
            'model_has_roles',
            'model_has_permissions',
            'role_has_permissions',
            'user_profiles',
            'step_records',
            'walking_sessions',
            'step_evidences',
            'health_activities',
            'activity_submissions',
            'activity_categories',
            'point_rules',
            'point_transactions',
            'point_wallets',
            'challenges',
            'challenge_participants',
            'challenge_progress',
            'badges',
            'user_badges',
            'rewards',
            'reward_redemptions',
            'notifications',
            'push_subscriptions',
            'fraud_alerts',
            'audit_logs',
            'consent_records',
            'system_settings',
        ];

        foreach ($requiredTables as $requiredTable) {
            $this->assertTrue(Schema::hasTable($requiredTable), "Missing required table: {$requiredTable}");
        }
    }

    public function test_production_seeders_create_configuration_without_mock_users(): void
    {
        config()->set('wellpoint.bootstrap_super_admin.email');
        config()->set('wellpoint.bootstrap_super_admin.password');

        $this->seed(DatabaseSeeder::class);

        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('roles', 3);
        $this->assertDatabaseCount('point_rules', 5);
        $this->assertDatabaseCount('system_settings', 7);
    }

    public function test_default_step_point_tiers_match_the_approved_business_rules(): void
    {
        config()->set('wellpoint.bootstrap_super_admin.email');
        config()->set('wellpoint.bootstrap_super_admin.password');

        $this->seed(DatabaseSeeder::class);

        $tiers = PointRule::query()
            ->where('rule_type', 'step_tier')
            ->orderBy('minimum_value')
            ->get(['minimum_value', 'maximum_value', 'points'])
            ->map(fn (PointRule $rule): array => [
                $rule->minimum_value,
                $rule->maximum_value,
                $rule->points,
            ])
            ->all();

        $this->assertSame([
            [0, 2999, 0],
            [3000, 4999, 1],
            [5000, 6999, 2],
            [7000, 9999, 3],
            [10000, null, 5],
        ], $tiers);
    }
}
