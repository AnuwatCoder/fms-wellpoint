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
use Livewire\Livewire;
use Tests\TestCase;

class LeaderboardPrivacyTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
    }

    public function test_leaderboard_excludes_opted_out_members_and_uses_only_aliases_even_for_legacy_profiles(): void
    {
        $department = Department::factory()->create(['name' => 'งานบริหาร']);
        $masked = User::factory()->create(['name' => 'ชื่อที่ต้องปกปิด', 'department_id' => $department->id]);
        UserProfile::factory()->create([
            'user_id' => $masked->id,
            'leaderboard_opt_in' => true,
            'preferred_name' => null,
            'show_real_name_on_leaderboard' => true,
        ]);
        PointWallet::factory()->create(['user_id' => $masked->id, 'lifetime_earned_points' => 20]);

        $visible = User::factory()->create(['name' => 'สมหญิง ใจดี', 'department_id' => $department->id]);
        UserProfile::factory()->create([
            'user_id' => $visible->id,
            'preferred_name' => 'หญิง',
            'leaderboard_alias' => 'ดาวเหนือ',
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
        $this->assertSame('ดาวเหนือ', $individuals[1]->display_name);
        $this->assertSame(30, $departments->sole()->points);
        $this->assertSame(2, $departments->sole()->members);

        $viewer = User::factory()->create()->assignRole(UserRole::Staff->value);
        $this->actingAs($viewer)->get(route('leaderboard'))->assertOk()
            ->assertSee('ดาวเหนือ')
            ->assertDontSee(['ชื่อที่ต้องปกปิด', 'สมหญิง ใจดี', 'หญิง', 'งานบริหาร', 'ไม่ระบุหน่วยงาน', 'แสดงชื่อจริง']);
    }

    public function test_departments_are_ranked_by_combined_points_without_listing_individuals(): void
    {
        $viewer = User::factory()->create()->assignRole(UserRole::Staff->value);
        $office = Department::factory()->create(['name' => 'งานบริหาร']);
        $finance = Department::factory()->create(['name' => 'งานการเงิน']);
        $deleted = Department::factory()->create(['name' => 'หน่วยงานที่ลบแล้ว']);
        $deleted->delete();

        foreach ([
            [$office, 'ดาวเหนือ', 650],
            [$office, 'ดาวใต้', 550],
            [$finance, 'ดวงจันทร์', 950],
            [$deleted, 'พระอาทิตย์', 2000],
        ] as [$department, $alias, $points]) {
            $member = User::factory()->for($department)->create();
            UserProfile::factory()->for($member)->create(['leaderboard_alias' => $alias]);
            PointWallet::factory()->for($member)->create(['lifetime_earned_points' => $points]);
        }

        Livewire::actingAs($viewer)->test('pages::leaderboard')
            ->call('setMode', 'departments')
            ->assertSeeHtmlInOrder(['#1', 'งานบริหาร', 'ผู้เข้าร่วม 2 คน', '1,200', '#2', 'งานการเงิน', 'ผู้เข้าร่วม 1 คน', '950'])
            ->assertDontSee(['ดาวเหนือ', 'ดาวใต้', 'ดวงจันทร์', 'หน่วยงานที่ลบแล้ว']);
    }

    public function test_leaderboard_shows_only_the_top_ten_individuals_and_departments(): void
    {
        $staff = User::factory()->create()->assignRole(UserRole::Staff->value);
        foreach (range(1, 11) as $points) {
            $label = sprintf('%02d', $points);
            $department = Department::factory()->create(['name' => "หน่วยงาน $label"]);
            $member = User::factory()->for($department)->create();
            UserProfile::factory()->for($member)->create([
                'leaderboard_alias' => "ผู้เข้าร่วม $label",
            ]);
            PointWallet::factory()->for($member)->create(['lifetime_earned_points' => $points]);
        }

        Livewire::actingAs($staff)->test('pages::leaderboard')
            ->assertSeeHtmlInOrder(['#1', 'ผู้เข้าร่วม 11', '#10', 'ผู้เข้าร่วม 02'])
            ->assertDontSee('ผู้เข้าร่วม 01')
            ->call('setMode', 'departments')
            ->assertDontSee('ผู้เข้าร่วม 11')
            ->assertSeeHtmlInOrder(['#1', 'หน่วยงาน 11', '#10', 'หน่วยงาน 02'])
            ->assertDontSee('หน่วยงาน 01');
    }

    public function test_staff_can_open_leaderboard_and_manage_privacy_controls(): void
    {
        $staff = User::factory()->create();
        $staff->assignRole(UserRole::Staff->value);
        UserProfile::factory()->for($staff)->create([
            'leaderboard_alias' => 'นักเดินยามเช้า',
            'show_real_name_on_leaderboard' => true,
        ]);
        PointWallet::factory()->for($staff)->create(['lifetime_earned_points' => 100]);

        $this->actingAs($staff)
            ->get(route('leaderboard'))
            ->assertOk()
            ->assertSee('การตั้งค่าความเป็นส่วนตัว');

        Livewire::actingAs($staff)->test('pages::leaderboard')
            ->assertSee('นักเดินยามเช้า')
            ->set('optIn', false)->call('savePrivacy')
            ->assertDontSee('นักเดินยามเช้า')
            ->set('optIn', true)->call('savePrivacy')
            ->assertSee('นักเดินยามเช้า');

        $this->assertDatabaseHas('user_profiles', [
            'user_id' => $staff->id,
            'leaderboard_opt_in' => true,
            'show_real_name_on_leaderboard' => false,
        ]);
    }
}
