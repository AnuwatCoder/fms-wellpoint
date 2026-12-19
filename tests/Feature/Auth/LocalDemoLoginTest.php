<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\UserRole;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Laravel\Socialite\Facades\Socialite;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class LocalDemoLoginTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_local_demo_uses_only_the_seeded_staff_account_and_logs_out_without_sso(): void
    {
        $user = $this->demoStaff();
        $this->app->detectEnvironment(fn () => 'local');
        config(['wellpoint.demo_login' => true]);
        Socialite::shouldReceive('driver')->never();

        $this->get(route('register'))->assertRedirect(route('login'));
        $this->get(route('authentik.redirect'))->assertRedirect(route('login'));
        $this->get(route('login'))->assertOk()->assertSee('เข้าสู่ระบบด้วยบัญชีพนักงานจำลอง');

        $this->withSession(['authentik_id_token' => 'stale-token'])
            ->post(route('auth.demo'), ['_token' => csrf_token(), 'email' => 'admin@demo.test'])
            ->assertRedirect(route('health-profile.edit'))
            ->assertSessionMissing('authentik_id_token');

        $this->assertAuthenticatedAs($user);
        $this->get(route('health-profile.edit'))->assertOk()->assertSeeText('กรุณาใช้ข้อมูลสมมติ');
        $this->put(route('health-profile.update'), [
            '_token' => csrf_token(),
            'leaderboard_alias' => 'นักเดินจำลอง',
            'weight_kg' => '62.5',
            'height_cm' => '165',
            'age' => '32',
        ])->assertRedirect(route('dashboard', absolute: false));
        $this->get(route('dashboard'))->assertOk()->assertSee($user->name);
        $this->get(route('admin.ai.index'))->assertForbidden();
        $this->post(route('logout'), ['_token' => csrf_token()])->assertRedirect(route('home'));
        $this->assertGuest();

        $this->post(route('auth.demo'), ['_token' => csrf_token()])
            ->assertRedirect(route('dashboard', absolute: false));
    }

    public function test_super_admin_demo_opens_management_pages_without_sso_or_changing_staff_roles(): void
    {
        $staff = $this->demoStaff();
        $super = User::factory()->create([
            'email' => 'super@demo.test',
            'employee_no' => 'DEMO-SUPER',
        ])->assignRole(UserRole::SuperAdmin->value);
        $this->app->detectEnvironment(fn () => 'local');
        config(['wellpoint.demo_login' => true]);
        Socialite::shouldReceive('driver')->never();

        $this->get(route('login'))->assertOk()->assertSeeText('เข้าสู่ระบบเป็น Super Admin');
        $this->post(route('auth.demo'), ['_token' => csrf_token(), 'account' => 'super-admin'])
            ->assertRedirect(route('dashboard', absolute: false));

        $this->assertAuthenticatedAs($super);
        $this->assertTrue($staff->refresh()->hasExactRoles(UserRole::Staff->value));
        $this->get(route('dashboard'))->assertOk()->assertSee(route('admin.ai.index'));
        $this->get(route('admin.ai.index'))->assertOk()->assertSeeText('การเชื่อมต่อ AI');
        $this->get(route('health-profile.edit'))->assertOk()->assertSeeText('กรุณาใช้ข้อมูลสมมติ');
        $this->post(route('logout'), ['_token' => csrf_token()])->assertRedirect(route('home'));
        $this->assertGuest();
    }

    public function test_demo_refuses_unlisted_accounts_and_does_not_promote_a_mismatched_account(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $user = User::factory()->create([
            'email' => 'super@demo.test',
            'employee_no' => 'DEMO-SUPER',
        ])->assignRole(UserRole::Staff->value);
        $this->app->detectEnvironment(fn () => 'local');
        config(['wellpoint.demo_login' => true]);

        $this->get(route('login'))->assertOk();
        $this->post(route('auth.demo'), ['_token' => csrf_token(), 'account' => 'admin'])->assertNotFound();
        $this->post(route('auth.demo'), ['_token' => csrf_token(), 'account' => 'super-admin'])
            ->assertRedirect(route('login'))->assertSessionHas('status_variant', 'error');

        $this->assertGuest();
        $this->assertTrue($user->refresh()->hasExactRoles(UserRole::Staff->value));
    }

    #[DataProvider('disabledContexts')]
    public function test_demo_is_unavailable_outside_explicit_local_use(string $environment, bool $enabled, string $address): void
    {
        $this->app->detectEnvironment(fn () => $environment);
        config(['wellpoint.demo_login' => $enabled]);
        $this->withServerVariables(['REMOTE_ADDR' => $address]);

        $this->get(route('login'))->assertOk()->assertDontSeeText(['เข้าสู่ระบบด้วยบัญชีพนักงานจำลอง', 'เข้าสู่ระบบเป็น Super Admin']);
        $this->post(route('auth.demo'), ['_token' => csrf_token()])->assertNotFound();
        $this->post(route('auth.demo'), ['_token' => csrf_token(), 'account' => 'super-admin'])->assertNotFound();
        $this->assertGuest();
    }

    /** @return array<string, array{string, bool, string}> */
    public static function disabledContexts(): array
    {
        return [
            'production' => ['production', true, '127.0.0.1'],
            'disabled' => ['local', false, '127.0.0.1'],
            'remote' => ['local', true, '192.0.2.1'],
        ];
    }

    public function test_demo_rejects_a_staff_account_with_an_extra_admin_role(): void
    {
        $user = $this->demoStaff();
        $user->assignRole(UserRole::Admin->value);
        $this->app->detectEnvironment(fn () => 'local');
        config(['wellpoint.demo_login' => true]);

        $this->withSession(['_token' => 'test-token'])
            ->post(route('auth.demo'), ['_token' => 'test-token'])
            ->assertRedirect(route('login'))
            ->assertSessionHas('status_variant', 'error');
        $this->assertGuest();
    }

    private function demoStaff(): User
    {
        $this->seed(RolePermissionSeeder::class);

        return User::factory()->create([
            'email' => 'staff@demo.test',
            'employee_no' => 'DEMO-STAFF',
        ])->assignRole(UserRole::Staff->value);
    }
}
