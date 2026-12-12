<?php

namespace Tests\Feature\Settings;

use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class ProfileUpdateTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_profile_page_displays_authentik_managed_identity(): void
    {
        $user = User::factory()->create([
            'name' => 'Authentik Member',
            'email' => 'member@example.com',
        ]);

        $this->actingAs($user)
            ->get(route('profile.edit'))
            ->assertOk()
            ->assertSee('ข้อมูลบัญชีนี้จัดการโดย Authentik ขององค์กร')
            ->assertSee('Authentik Member')
            ->assertSee('member@example.com')
            ->assertSee('readonly', false)
            ->assertDontSee('data-test="update-profile-button"', false);
    }
}
