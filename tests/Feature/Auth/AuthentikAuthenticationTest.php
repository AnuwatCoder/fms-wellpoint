<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\UserRole;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Exceptions;
use InvalidArgumentException;
use Laravel\Socialite\Facades\Socialite;
use Mockery;
use SocialiteProviders\Manager\OAuth2\User as OpenIdUser;
use SocialiteProviders\OpenIDConnect\Provider;
use Tests\TestCase;

class AuthentikAuthenticationTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_failed_oidc_discovery_returns_guests_to_login_with_a_safe_message(): void
    {
        Exceptions::fake();
        $provider = Mockery::mock(Provider::class);
        $provider->shouldReceive('redirect')->once()
            ->andThrow(new InvalidArgumentException('Unable to get the OIDC configuration: 404 Not Found'));
        Socialite::shouldReceive('driver')->once()->with('oidc_authentik')->andReturn($provider);

        $response = $this->get(route('authentik.redirect'));

        $response->assertRedirect(route('login'))
            ->assertSessionHas('status_variant', 'error')
            ->assertSessionHas('status', 'ไม่สามารถเข้าสู่ระบบด้วย Authentik ได้ โปรดลองอีกครั้งหรือติดต่อผู้ดูแลระบบ');
        $this->assertGuest();
        Exceptions::assertReported(InvalidArgumentException::class);
    }

    public function test_first_authentik_sign_in_creates_a_pending_participant_without_a_login_session(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $this->mockCallback($this->identity(
            subject: 'authentik-user-123',
            email: 'MEMBER@example.com',
            name: 'Authentik Member',
        ));

        $response = $this->get(route('authentik.callback'));

        $user = User::query()->where('authentik_id', 'authentik-user-123')->sole();

        $response
            ->assertRedirect(route('login'))
            ->assertSessionHas('status_variant', 'warning')
            ->assertSessionMissing('authentik_id_token');

        $this->assertGuest();
        $this->get(route('login'))->assertOk()->assertSee('กรุณารอผู้ดูแลระบบอนุมัติ');
        $this->get(route('health-profile.edit'))->assertRedirect(route('login'));
        $this->assertSame('member@example.com', $user->email);
        $this->assertSame('Authentik Member', $user->name);
        $this->assertNull($user->password);
        $this->assertNotNull($user->email_verified_at);
        $this->assertNull($user->approved_at);
        $this->assertNull($user->last_login_at);
        $this->assertNull($user->joined_project_at);
        $this->assertTrue($user->hasRole(UserRole::Staff->value));
        $this->assertFalse($user->hasRole(UserRole::SuperAdmin->value));
        $this->assertDatabaseHas('user_profiles', ['user_id' => $user->id, 'locale' => 'th']);
        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $user->id,
            'auditable_type' => User::class,
            'auditable_id' => $user->id,
            'event' => 'authentik.user_provisioned',
        ]);
    }

    public function test_retrying_sign_in_cannot_approve_a_pending_account(): void
    {
        $user = User::factory()->pendingApproval()->create(['email' => 'waiting@example.com']);
        $this->mockCallback($this->identity('waiting-id', $user->email, 'Waiting'));

        $this->get(route('authentik.callback'))->assertRedirect(route('login'))
            ->assertSessionHas('status_variant', 'warning')->assertSessionMissing('authentik_id_token');

        $this->assertGuest();
        $this->assertNull($user->refresh()->approved_at);
        $this->assertNull($user->last_login_at);
        $this->assertSame('waiting-id', $user->authentik_id);
        $this->assertDatabaseCount('users', 1);
    }

    public function test_different_authentik_subject_cannot_take_over_an_approved_account_by_email(): void
    {
        $user = User::factory()->create(['authentik_id' => 'original']);
        $this->mockCallback($this->identity('new-subject', $user->email, 'Another Member'));

        $this->get(route('authentik.callback'))->assertRedirect(route('login'))
            ->assertSessionHas('status_variant', 'error');

        $this->assertGuest();
        $this->assertSame('original', $user->refresh()->authentik_id);
    }

    public function test_existing_user_is_linked_by_email_and_keeps_their_role(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $user = User::factory()->create([
            'name' => 'Old Name',
            'email' => 'admin@example.com',
            'approved_at' => now()->subWeek(),
        ]);
        $approvedAt = $user->approved_at->timestamp;
        $user->assignRole(UserRole::Admin->value);

        $this->mockCallback($this->identity(
            subject: 'authentik-admin-456',
            email: 'admin@example.com',
            name: 'Updated Name',
        ));

        $this->get(route('authentik.callback'))->assertRedirect(route('dashboard', absolute: false));

        $user->refresh();

        $this->assertAuthenticatedAs($user);
        $this->assertDatabaseCount('users', 1);
        $this->assertSame('authentik-admin-456', $user->authentik_id);
        $this->assertSame('Updated Name', $user->name);
        $this->assertNull($user->password);
        $this->assertSame($approvedAt, $user->approved_at->timestamp);
        $this->assertTrue($user->hasRole(UserRole::Admin->value));
        $this->assertFalse($user->hasRole(UserRole::Staff->value));
        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $user->id,
            'event' => 'authentik.user_linked',
        ]);
    }

    public function test_suspended_local_user_cannot_sign_in_through_authentik(): void
    {
        $user = User::factory()->create([
            'email' => 'suspended@example.com',
            'status' => 'suspended',
            'authentik_id' => null,
        ]);
        $this->mockCallback($this->identity(
            subject: 'authentik-suspended-789',
            email: 'suspended@example.com',
            name: 'Suspended Member',
        ));

        $this->get(route('authentik.callback'))
            ->assertRedirect(route('login'))
            ->assertSessionHas('status_variant', 'error');

        $this->assertGuest();
        $this->assertNull($user->refresh()->authentik_id);
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_conflicting_subject_and_email_are_rejected_without_relinking_users(): void
    {
        $subjectOwner = User::factory()->create([
            'authentik_id' => 'authentik-conflict',
            'email' => 'first@example.com',
        ]);
        $emailOwner = User::factory()->create([
            'authentik_id' => null,
            'email' => 'second@example.com',
        ]);
        $this->mockCallback($this->identity(
            subject: 'authentik-conflict',
            email: 'second@example.com',
            name: 'Conflicting Identity',
        ));

        $this->get(route('authentik.callback'))
            ->assertRedirect(route('login'))
            ->assertSessionHas('status_variant', 'error');

        $this->assertGuest();
        $this->assertSame('first@example.com', $subjectOwner->refresh()->email);
        $this->assertNull($emailOwner->refresh()->authentik_id);
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_logout_uses_the_authentik_end_session_flow_when_an_id_token_exists(): void
    {
        $user = User::factory()->create();
        $provider = Mockery::mock(Provider::class);
        $provider->shouldReceive('logout')
            ->once()
            ->with('signed-id-token', route('authentik.logged-out'))
            ->andReturn(new RedirectResponse('https://auth.example.test/end-session'));

        Socialite::shouldReceive('driver')
            ->once()
            ->with('oidc_authentik')
            ->andReturn($provider);

        $this->withSession(['authentik_id_token' => 'signed-id-token'])
            ->actingAs($user)
            ->post(route('logout'))
            ->assertRedirect('https://auth.example.test/end-session');

        $this->assertGuest();
    }

    public function test_post_logout_callback_requires_the_matching_state(): void
    {
        $provider = Mockery::mock(Provider::class);
        $provider->shouldReceive('validateLogoutState')->once()->andReturnFalse();

        Socialite::shouldReceive('driver')
            ->once()
            ->with('oidc_authentik')
            ->andReturn($provider);

        $this->get(route('authentik.logged-out'))->assertForbidden();
    }

    public function test_post_logout_callback_ends_the_local_session_when_state_matches(): void
    {
        $provider = Mockery::mock(Provider::class);
        $provider->shouldReceive('validateLogoutState')->once()->andReturnTrue();

        Socialite::shouldReceive('driver')
            ->once()
            ->with('oidc_authentik')
            ->andReturn($provider);

        $this->get(route('authentik.logged-out'))->assertRedirect(route('home'));

        $this->assertGuest();
    }

    public function test_approved_member_can_complete_onboarding_and_the_authentik_name_is_escaped(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $member = User::factory()->pendingApproval()->create([
            'authentik_id' => 'authentik-unsafe-name',
            'email' => 'safe@example.com',
            'requires_health_profile' => true,
        ])->assignRole(UserRole::Staff->value);
        $admin = User::factory()->create()->assignRole(UserRole::Admin->value);
        $this->actingAs($admin)->patch(route('admin.participants.update', $member), ['decision' => 'approve'])
            ->assertSessionHas('success');
        $this->post(route('logout'))->assertRedirect(route('home'));

        $this->mockCallback($this->identity(
            subject: 'authentik-unsafe-name',
            email: 'safe@example.com',
            name: '<script>alert("xss")</script>',
        ));

        $this->get(route('authentik.callback'))->assertRedirect(route('health-profile.edit'))
            ->assertSessionHas('authentik_id_token', 'signed-id-token');
        $this->assertAuthenticatedAs($member);
        $this->assertNotNull($member->refresh()->last_login_at);
        $this->put(route('health-profile.update'), [
            'leaderboard_alias' => 'นักเดิน',
            'weight_kg' => 60,
            'height_cm' => 165,
            'age' => 30,
        ])->assertRedirect(route('dashboard', absolute: false));

        $this->get(route('dashboard'))
            ->assertOk()
            ->assertSee('&lt;script&gt;', false)
            ->assertDontSee('<script>alert("xss")</script>', false);
    }

    private function mockCallback(OpenIdUser $identity): void
    {
        $provider = Mockery::mock(Provider::class);
        $provider->shouldReceive('user')->once()->andReturn($identity);

        Socialite::shouldReceive('driver')
            ->once()
            ->with('oidc_authentik')
            ->andReturn($provider);
    }

    private function identity(string $subject, string $email, string $name): OpenIdUser
    {
        return (new OpenIdUser)
            ->setRaw([
                'sub' => $subject,
                'email' => $email,
                'name' => $name,
                'role' => UserRole::SuperAdmin->value,
            ])
            ->map([
                'id' => $subject,
                'email' => $email,
                'name' => $name,
                'role' => UserRole::SuperAdmin->value,
            ])
            ->setAccessTokenResponseBody(['id_token' => 'signed-id-token']);
    }
}
