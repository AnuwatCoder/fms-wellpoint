<?php

namespace Tests\Feature;

use App\Models\User;
use App\UserRole;
use Database\Seeders\BootstrapSuperAdminSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

class RoleAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_staff_receive_member_permissions_without_administrative_access(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $user = User::factory()->create();
        $user->assignRole(UserRole::Staff->value);

        $this->assertTrue($user->can('steps.submit'));
        $this->assertTrue($user->can('rewards.redeem'));
        $this->assertFalse($user->can('evidences.review'));
        $this->assertFalse($user->can('settings.manage'));
    }

    public function test_admin_can_review_evidence_and_manage_project_settings_but_cannot_manage_roles(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $user = User::factory()->create();
        $user->assignRole(UserRole::Admin->value);

        $this->assertTrue($user->can('evidences.review'));
        $this->assertTrue($user->can('reports.export'));
        $this->assertTrue($user->can('settings.manage'));
        $this->assertFalse($user->can('roles.manage'));
    }

    public function test_super_admin_gate_allows_registered_and_future_abilities(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $user = User::factory()->create();
        $user->assignRole(UserRole::SuperAdmin->value);

        $this->actingAs($user);

        $this->assertTrue(Gate::allows('settings.manage'));
        $this->assertTrue(Gate::allows('future.ability'));
    }

    public function test_bootstrap_seeder_creates_super_admin_only_from_explicit_configuration(): void
    {
        config()->set('wellpoint.bootstrap_super_admin', [
            'name' => 'Foundation Admin',
            'email' => 'foundation-admin@example.com',
            'password' => 'a-secure-bootstrap-password',
        ]);
        $this->seed(RolePermissionSeeder::class);

        $this->seed(BootstrapSuperAdminSeeder::class);

        $user = User::query()->where('email', 'foundation-admin@example.com')->firstOrFail();
        $profile = $user->profile()->firstOrFail();

        $this->assertTrue($user->hasRole(UserRole::SuperAdmin->value));
        $this->assertNotNull($user->email_verified_at);
        $this->assertModelExists($profile);
    }
}
