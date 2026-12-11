<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\PointWallet;
use App\Models\User;
use App\Models\UserProfile;
use App\Services\LeaderboardService;
use App\UserRole;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class LeaderboardPrivacyTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
    }

    public function test_leaderboard_excludes_opted_out_members_and_masks_names_by_default(): void
    {
        $department = Department::factory()->create(['name' => 'งานบริหาร']);
        $masked = User::factory()->create(['name' => 'ชื่อที่ต้องปกปิด', 'department_id' => $department->id]);
        UserProfile::factory()->create([
            'user_id' => $masked->id,
            'leaderboard_opt_in' => true,
            'show_real_name_on_leaderboard' => false,
        ]);
        PointWallet::factory()->create(['user_id' => $masked->id, 'lifetime_earned_points' => 20]);

        $visible = User::factory()->create(['name' => 'สมหญิง ใจดี', 'department_id' => $department->id]);
        UserProfile::factory()->create([
            'user_id' => $visible->id,
            'preferred_name' => 'หญิง',
            'leaderboard_opt_in' => true,
            'show_real_name_on_leaderboard' => true,
        ]);
        PointWallet::factory()->create(['user_id' => $visible->id, 'lifetime_earned_points' => 10]);

        $hidden = User::factory()->create(['department_id' => $department->id]);
        UserProfile::factory()->create(['user_id' => $hidden->id, 'leaderboard_opt_in' => false]);
        PointWallet::factory()->create(['user_id' => $hidden->id, 'lifetime_earned_points' => 100]);

        $service = app(LeaderboardService::class);
        $individuals = $service->individuals();
        $departments = $service->departments();

        $this->assertCount(2, $individuals);
        $this->assertStringStartsWith('สมาชิก ', $individuals[0]->display_name);
        $this->assertSame('หญิง', $individuals[1]->display_name);
        $this->assertSame(30, $departments->sole()->points);
        $this->assertSame(2, $departments->sole()->members);
    }

    public function test_staff_can_open_leaderboard_and_manage_privacy_controls(): void
    {
        $staff = User::factory()->create();
        $staff->assignRole(UserRole::Staff->value);
        UserProfile::factory()->create(['user_id' => $staff->id]);

        $this->actingAs($staff)
            ->get(route('leaderboard'))
            ->assertOk()
            ->assertSee('การตั้งค่าความเป็นส่วนตัว');
    }
}
