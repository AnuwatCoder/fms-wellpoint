<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\PointWallet;
use App\Models\User;
use App\Models\UserProfile;
use App\Services\DashboardMetrics;
use App\Services\LeaderboardService;
use App\UserRole;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class ParticipantManagementTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
    }

    public function test_admin_can_search_and_filter_the_queue_with_pending_members_first(): void
    {
        $admin = User::factory()->create()->assignRole(UserRole::Admin->value);
        $waiting = User::factory()->pendingApproval()->create([
            'name' => 'ทดสอบ <script>ชื่อ</script>',
            'email' => 'waiting@example.com',
        ])->assignRole(UserRole::Staff->value);
        $approved = User::factory()->create(['email' => 'approved@example.com'])->assignRole(UserRole::Staff->value);
        $other = User::factory()->pendingApproval()->create()->assignRole(UserRole::Staff->value);
        $super = User::factory()->create()->assignRole(UserRole::SuperAdmin->value);

        $this->actingAs($admin)->get(route('admin.participants.index'))->assertOk()
            ->assertSee('จัดการผู้เข้าร่วม')
            ->assertSeeInOrder([$waiting->email, 'ตรวจคำขอ', $approved->email])
            ->assertSee($waiting->name)->assertDontSee($waiting->name, false)
            ->assertDontSee($super->email)
            ->assertSee(route('admin.participants.update', $waiting), false);

        $this->get(route('admin.participants.index', ['status' => 'pending', 'q' => 'waiting']))
            ->assertOk()->assertSee($waiting->email)->assertDontSee([$other->email, $approved->email]);
        $this->get(route('admin.participants.index', ['status' => 'approved']))
            ->assertOk()->assertSee($approved->email)->assertDontSee([$other->email, $waiting->email]);
    }

    public function test_participant_pagination_starts_after_fifteen_filtered_rows_and_preserves_filters(): void
    {
        $admin = User::factory()->create()->assignRole(UserRole::Admin->value);
        $first = User::factory()->pendingApproval()->create(['name' => 'Applicant One']);
        User::factory()->pendingApproval()->count(14)->create(['name' => 'Applicant']);
        User::factory()->create(['name' => 'Applicant Approved']);
        $filters = ['status' => 'pending', 'q' => 'Applicant'];
        $url = route('admin.participants.index', $filters);
        $next = route('admin.participants.index', [...$filters, 'page' => 2]);

        $this->actingAs($admin)->get($url)->assertOk()->assertSee($first->email)
            ->assertDontSeeHtml('rel="next"')->assertDontSee('Applicant Approved');

        $last = User::factory()->pendingApproval()->create(['name' => 'Applicant Sixteen']);
        $this->get($url)->assertOk()->assertSee($next)->assertSee($last->email)->assertDontSee($first->email)
            ->assertViewHas('items', fn ($items) => $items->count() === 15);
        $this->get($next)->assertOk()->assertSee($first->email)->assertDontSee($last->email)
            ->assertViewHas('items', fn ($items) => $items->count() === 1);

        $this->from($next)->patch(route('admin.participants.update', $first), ['decision' => 'approve'])
            ->assertRedirect($next);
        $this->get($next)->assertRedirect(route('admin.participants.index', [...$filters, 'page' => 1]))
            ->assertSessionHas('success');
    }

    public function test_staff_cannot_open_or_change_participants_and_admins_cannot_manage_each_other(): void
    {
        $staff = User::factory()->create()->assignRole(UserRole::Staff->value);
        $waiting = User::factory()->pendingApproval()->create()->assignRole(UserRole::Staff->value);
        $admin = User::factory()->create()->assignRole(UserRole::Admin->value);
        $super = User::factory()->create()->assignRole([UserRole::SuperAdmin->value, UserRole::Staff->value]);

        $this->actingAs($staff)->get(route('dashboard'))->assertOk()->assertDontSee('จัดการผู้เข้าร่วม');
        $this->get(route('admin.participants.index'))->assertForbidden();
        $this->patch(route('admin.participants.update', $waiting), ['decision' => 'approve'])->assertForbidden();
        $this->actingAs($admin)->patch(route('admin.participants.update', $super), ['decision' => 'suspend'])->assertNotFound();
        $this->patch(route('admin.participants.update', $admin), ['decision' => 'suspend'])->assertNotFound();

        $this->assertNull($waiting->refresh()->approved_at);
        $this->assertSame('active', $super->refresh()->status);
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_super_admin_approval_is_audited_and_stale_or_injected_decisions_are_refused(): void
    {
        $admin = User::factory()->create()->assignRole(UserRole::SuperAdmin->value);
        $member = User::factory()->pendingApproval()->create()->assignRole(UserRole::Staff->value);
        $url = route('admin.participants.update', $member);

        $this->actingAs($admin)->patch($url, ['decision' => 'restore'])->assertSessionHasErrors('decision');
        $this->assertNull($member->refresh()->approved_at);
        $this->patch($url, ['decision' => 'approve', 'role' => 'super-admin', 'status' => 'suspended'])
            ->assertSessionHas('success');
        $this->patch($url, ['decision' => 'reject'])->assertSessionHasErrors('decision');

        $this->assertNotNull($member->refresh()->approved_at);
        $this->assertNotNull($member->joined_project_at);
        $this->assertSame('active', $member->status);
        $this->assertTrue($member->hasExactRoles(UserRole::Staff->value));
        $this->assertDatabaseCount('audit_logs', 1);
        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $admin->id,
            'auditable_type' => User::class,
            'auditable_id' => $member->id,
            'event' => 'participant.approved',
        ]);
    }

    public function test_rejection_and_reopening_never_grant_access_without_approval(): void
    {
        $admin = User::factory()->create()->assignRole(UserRole::Admin->value);
        $member = User::factory()->pendingApproval()->create()->assignRole(UserRole::Staff->value);
        $url = route('admin.participants.update', $member);

        $this->actingAs($admin)->patch($url, ['decision' => 'reject'])->assertSessionHas('success');
        $this->assertSame('inactive', $member->refresh()->status);
        $this->get(route('admin.participants.index', ['status' => 'rejected']))
            ->assertOk()->assertSee($member->email)->assertSee('นำกลับไปรออนุมัติ');
        $this->patch($url, ['decision' => 'reopen'])->assertSessionHas('success');

        $this->assertSame('active', $member->refresh()->status);
        $this->assertNull($member->approved_at);
        $this->actingAs($member)->get(route('dashboard'))->assertForbidden();
        $this->assertGuest();
    }

    public function test_admin_can_suspend_and_restore_an_approved_participant(): void
    {
        $admin = User::factory()->create()->assignRole(UserRole::Admin->value);
        $member = User::factory()->create()->assignRole(UserRole::Staff->value);
        $url = route('admin.participants.update', $member);

        $this->actingAs($admin)->patch($url, ['decision' => 'suspend'])->assertSessionHas('success');
        $this->assertSame('suspended', $member->refresh()->status);
        $this->get(route('admin.participants.index', ['status' => 'suspended']))
            ->assertOk()->assertSee($member->email)->assertSee('เปิดใช้งานอีกครั้ง');
        $this->actingAs($member)->get(route('dashboard'))->assertForbidden();

        $this->actingAs($admin)->patch($url, ['decision' => 'restore'])->assertSessionHas('success');
        $this->actingAs($member->refresh())->get(route('dashboard'))->assertOk();
    }

    public function test_only_active_departments_can_be_assigned_to_approved_participants(): void
    {
        $admin = User::factory()->create()->assignRole(UserRole::Admin->value);
        $member = User::factory()->create()->assignRole(UserRole::Staff->value);
        $department = Department::factory()->create();
        $inactive = Department::factory()->create(['is_active' => false]);
        $url = route('admin.participants.update', $member);

        $this->actingAs($admin)->patch($url, ['decision' => 'department', 'department_id' => $inactive->id])
            ->assertSessionHasErrors('department_id');
        $this->assertNull($member->refresh()->department_id);
        $this->patch($url, ['decision' => 'department', 'department_id' => $department->id])->assertSessionHas('success');

        $this->assertSame($department->id, $member->refresh()->department_id);
        $this->get(route('admin.participants.index'))->assertOk()->assertSee($department->name);
    }

    public function test_pending_members_do_not_affect_either_leaderboard_or_dashboard_rank(): void
    {
        $department = Department::factory()->create();
        $waiting = User::factory()->pendingApproval()->for($department)->create();
        $approved = User::factory()->for($department)->create();
        UserProfile::factory()->for($waiting)->create();
        UserProfile::factory()->for($approved)->create(['leaderboard_alias' => 'นักเดิน']);
        PointWallet::factory()->for($waiting)->create(['lifetime_earned_points' => 200]);
        PointWallet::factory()->for($approved)->create(['lifetime_earned_points' => 100]);

        $service = app(LeaderboardService::class);
        $this->assertSame('นักเดิน', $service->individuals()->sole()->display_name);
        $this->assertSame(100, $service->departments()->sole()->points);
        $this->assertSame(1, app(DashboardMetrics::class)->forUser($approved)['rank']);
    }
}
