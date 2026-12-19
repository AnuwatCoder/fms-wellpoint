<?php

namespace Tests\Feature\Settings;

use App\Models\PointWallet;
use App\Models\User;
use App\Models\UserProfile;
use App\Services\LeaderboardService;
use App\UserRole;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class HealthProfileTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_guests_cannot_open_or_submit_health_profiles(): void
    {
        $this->get(route('health-profile.edit'))->assertRedirect(route('login'));
        $this->put(route('health-profile.update'), [])->assertRedirect(route('login'));
    }

    public function test_pending_members_must_complete_the_profile_before_accessing_member_pages(): void
    {
        $user = User::factory()->create(['requires_health_profile' => true]);
        $this->actingAs($user);

        $this->get(route('dashboard'))->assertRedirect(route('health-profile.edit'));
        $this->get(route('profile.edit'))->assertRedirect(route('health-profile.edit'));
        $this->get(route('notices.index'))->assertRedirect(route('health-profile.edit'));
        $this->postJson(route('notices.read'))->assertForbidden();
        $this->get(route('health-profile.edit'))->assertOk()
            ->assertSeeText(['นามแฝง', 'น้ำหนัก', 'ส่วนสูง', 'อายุ', 'บันทึกและเริ่มใช้งาน']);
        $this->post(route('logout'))->assertRedirect(route('home'));
        $this->assertTrue($user->refresh()->requires_health_profile);
    }

    public function test_all_four_fields_are_required_and_invalid_values_keep_setup_pending(): void
    {
        $user = User::factory()->create(['requires_health_profile' => true]);
        $this->actingAs($user)->from(route('health-profile.edit'));

        $this->put(route('health-profile.update'), [])
            ->assertSessionHasErrors(['leaderboard_alias', 'weight_kg', 'height_cm', 'age']);

        $this->put(route('health-profile.update'), [
            'leaderboard_alias' => '    ', 'weight_kg' => 0, 'height_cm' => -1, 'age' => 19.5,
        ])->assertSessionHasErrors(['leaderboard_alias', 'weight_kg', 'height_cm', 'age']);

        $this->followingRedirects()->put(route('health-profile.update'), [
            'leaderboard_alias' => str_repeat('ก', 41), 'weight_kg' => '62.555', 'height_cm' => '301', 'age' => '121',
        ])->assertOk()->assertSeeText([
            'นามแฝงต้องไม่เกิน 40 ตัวอักษร', 'กรุณากรอกทศนิยมไม่เกิน 2 ตำแหน่ง',
            'กรุณากรอกส่วนสูง 1–300 เซนติเมตร', 'กรุณากรอกอายุ 1–120 ปี',
        ]);
        $this->assertTrue($user->refresh()->requires_health_profile);
        $this->assertDatabaseCount('user_profiles', 0);
    }

    public function test_setup_resumes_the_intended_page_and_shows_only_the_alias_in_rankings(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $user = User::factory()->create(['requires_health_profile' => true])->assignRole(UserRole::Staff->value);
        UserProfile::factory()->for($user)->create(['preferred_name' => 'ชื่อส่วนตัว']);
        PointWallet::factory()->for($user)->create(['lifetime_earned_points' => 200]);

        $this->actingAs($user)->withSession(['url.intended' => route('leaderboard')])
            ->put(route('health-profile.update'), [
                'leaderboard_alias' => '  นักเดิน <ต้นไม้>  ',
                'weight_kg' => '62.75',
                'height_cm' => '165.25',
                'age' => '32',
                'show_real_name_on_leaderboard' => true,
            ])->assertRedirect(route('leaderboard'));

        $this->assertFalse($user->refresh()->requires_health_profile);
        $profile = $user->profile()->sole();
        $this->assertSame('62.75', $profile->weight_kg);
        $this->assertSame('165.25', $profile->height_cm);
        $this->assertSame('32', $profile->age);
        $this->assertSame('ชื่อส่วนตัว', $profile->preferred_name);
        $this->assertFalse($profile->show_real_name_on_leaderboard);
        foreach (['weight_kg', 'height_cm', 'age'] as $field) {
            $this->assertArrayNotHasKey($field, $profile->toArray());
            $this->assertNotSame($profile->$field, $profile->getRawOriginal($field));
        }
        $this->get(route('leaderboard'))->assertOk()
            ->assertSee('นักเดิน &lt;ต้นไม้&gt;', false)
            ->assertDontSee(['ชื่อส่วนตัว', '62.75', '165.25']);
    }

    public function test_members_can_edit_only_their_own_profile_without_changing_privacy_preferences(): void
    {
        $member = User::factory()->create();
        UserProfile::factory()->for($member)->create(['leaderboard_alias' => 'ชื่อเดิม', 'leaderboard_opt_in' => false]);
        PointWallet::factory()->for($member)->create();
        $other = UserProfile::factory()->create(['leaderboard_alias' => 'คนอื่น']);

        $this->actingAs($member)->get(route('profile.edit'))->assertOk()->assertSee(route('health-profile.edit'));
        $this->get(route('health-profile.edit'))->assertOk()->assertSee('ชื่อเดิม');
        $this->put(route('health-profile.update'), [
            'user_id' => $other->user_id, 'leaderboard_opt_in' => true,
            'leaderboard_alias' => 'ชื่อใหม่', 'weight_kg' => '65', 'height_cm' => '170', 'age' => '27',
        ])->assertRedirect(route('profile.edit'));

        $this->assertSame('ชื่อใหม่', $member->profile()->sole()->leaderboard_alias);
        $this->assertSame('คนอื่น', $other->refresh()->leaderboard_alias);
        $this->assertCount(0, app(LeaderboardService::class)->individuals());
        $this->get(route('health-profile.edit'))->assertOk()->assertSee('ชื่อใหม่')->assertSee('value="65"', false);
    }
}
