<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_login_screen_only_offers_authentik(): void
    {
        $this->get(route('login'))
            ->assertOk()
            ->assertSee('เข้าสู่ระบบหรือสมัครสมาชิกด้วย Authentik')
            ->assertSee(route('authentik.redirect'), false)
            ->assertDontSee('name="password"', false)
            ->assertDontSee('name="email"', false);
    }

    public function test_local_password_login_and_registration_are_disabled(): void
    {
        $this->post('/login', [
            'email' => 'member@example.com',
            'password' => 'password',
        ])->assertStatus(405);

        $this->post('/register', [
            'name' => 'Member',
            'email' => 'member@example.com',
            'password' => 'password',
        ])->assertStatus(405);

        $this->assertGuest();
        $this->assertDatabaseCount('users', 0);
    }

    public function test_user_without_an_authentik_session_can_still_log_out_locally(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post(route('logout'))
            ->assertRedirect(route('home'));

        $this->assertGuest();
    }

    public function test_unverified_legacy_session_is_asked_to_sign_in_with_authentik_again(): void
    {
        $user = User::factory()->unverified()->create();

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertRedirect(route('verification.notice'));

        $this->get(route('verification.notice'))
            ->assertOk()
            ->assertSee('ออกจากระบบแล้วเข้าสู่ระบบด้วย Authentik อีกครั้ง');
    }
}
