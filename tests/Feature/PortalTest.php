<?php

namespace Tests\Feature;

use App\Models\ActivityCategory;
use App\Models\Department;
use App\Models\HealthActivity;
use App\Models\StepRecord;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PortalTest extends TestCase
{
    use LazilyRefreshDatabase;

    private User $staff;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $this->staff = User::factory()->create()->assignRole('staff');
        $this->admin = User::factory()->create()->assignRole('admin');
    }

    public function test_member_pages_use_personal_data_and_require_management_rights_for_admin_pages(): void
    {
        $today = now(config('wellpoint.display_timezone'))->toDateString();
        StepRecord::factory()->for($this->staff)->create(['activity_date' => $today]);
        StepRecord::factory()->for($this->admin)->create(['activity_date' => $today, 'verified_steps' => 9800]);

        $this->actingAs($this->staff)->get(route('health.index'))->assertOk()->assertSee('7,000')->assertDontSee('9,800')
            ->assertSee('4.90 กม.')->assertDontSee('เมนูผู้ดูแลระบบ');
        foreach (['goals.index', 'calendar.index', 'points.index', 'rules.index', 'privacy.index', 'tickets.index', 'announcements.index'] as $page) {
            $this->get(route($page))->assertOk();
        }
        $this->post(route('goals.update'), ['goal' => 0])->assertSessionHasErrors('goal');
        $this->post(route('goals.update'), ['goal' => 6450, 'user_id' => $this->admin->id])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(6450, $this->staff->refresh()->daily_step_goal);
        $this->assertNotSame(6450, $this->admin->refresh()->daily_step_goal);

        foreach (['overview', 'departments', 'points', 'rules', 'reports', 'risks', 'announcements', 'broadcast', 'tickets', 'settings', 'period'] as $page) {
            $this->get(route('admin.'.$page))->assertForbidden();
            $this->actingAs($this->admin)->get(route('admin.'.$page))->assertOk()->assertDontSee(route('admin.roles'));
            $this->actingAs($this->staff);
        }
        $this->post(route('admin.points.adjust', $this->admin))->assertForbidden();
        $this->post(route('admin.announcements.save'))->assertForbidden();
        $this->post(route('admin.broadcast.send'))->assertForbidden();
    }

    public function test_calendar_marks_local_start_and_end_dates_and_filters_out_drafts(): void
    {
        $category = ActivityCategory::create(['name' => 'กิจกรรม', 'slug' => 'fitness']);
        $data = [
            'activity_category_id' => $category->id, 'name' => 'กิจกรรมข้ามเดือน', 'slug' => 'midnight',
            'status' => 'published', 'frequency' => 'daily', 'evidence_type' => 'manual_check_in',
            'approval_mode' => 'automatic', 'points' => 2,
            'starts_at' => '2027-01-31 17:00:00', 'ends_at' => '2027-02-02 16:59:59',
        ];
        HealthActivity::create($data);
        HealthActivity::create([...$data, 'slug' => 'hidden', 'name' => 'กิจกรรมฉบับร่าง', 'status' => 'draft']);
        $this->actingAs($this->staff)->get(route('calendar.index', ['month' => '2027-02']))->assertOk()
            ->assertSee('01/02/2027 เริ่มกิจกรรม')->assertSee('02/02/2027 ปิดรับหลักฐาน')->assertDontSee('กิจกรรมฉบับร่าง');
        $this->get(route('calendar.index', ['day' => '2027-01-31']))->assertOk()->assertDontSee('กิจกรรมข้ามเดือน');
        $this->get(route('calendar.index', ['day' => '2027-02-02']))->assertOk()->assertSee('กิจกรรมข้ามเดือน');
        $this->get(route('calendar.index', ['day' => '2027-02-03']))->assertOk()->assertDontSee('กิจกรรมข้ามเดือน');
    }

    public function test_only_super_admin_can_review_personal_data_requests_and_edit_roles(): void
    {
        $super = User::factory()->create()->assignRole('super-admin');
        $this->actingAs($this->staff)->post(route('privacy.consent'), ['opt_in' => 1])->assertRedirect();
        $this->assertDatabaseHas('consent_records', ['user_id' => $this->staff->id, 'is_granted' => true]);
        $this->post(route('privacy.consent'), ['opt_in' => 0])->assertRedirect();
        $this->assertFalse($this->staff->profile->leaderboard_opt_in);
        $this->assertDatabaseHas('consent_records', ['user_id' => $this->staff->id, 'is_granted' => false]);
        $this->post(route('privacy.deletion'))->assertSessionHasErrors('confirm');
        for ($i = 0; $i < 2; $i++) {
            $this->post(route('privacy.deletion'), ['confirm' => 1])->assertRedirect();
        }
        $this->assertDatabaseCount('account_deletion_requests', 1);
        $id = DB::table('account_deletion_requests')->value('id');
        $this->actingAs($this->admin)->post(route('admin.privacy.resolve', $id))->assertForbidden();
        foreach (['roles', 'audit', 'privacy', 'status', 'authentik'] as $page) {
            $this->actingAs($this->admin)->get(route('admin.'.$page))->assertForbidden();
            $this->actingAs($super)->get(route('admin.'.$page))->assertOk();
        }
        $this->post(route('admin.privacy.resolve', $id), ['reference' => 'case-123'])->assertSessionHasNoErrors();
        $this->actingAs($this->staff)->get(route('privacy.index'))
            ->assertSee('case-123')
            ->assertSee(route('privacy.notice'), false);
        $role = ['role' => 'admin', 'confirm' => 1];
        $this->actingAs($super)->post(route('admin.roles.assign', $super), $role)->assertForbidden();
        $this->post(route('admin.roles.assign', $this->staff), $role)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertTrue($this->staff->refresh()->hasExactRoles('admin'));
        $this->assertDatabaseHas('audit_logs', ['event' => 'roles.assigned', 'user_id' => $super->id]);
    }

    public function test_announcements_observe_schedule_and_drafts_and_notifications_respect_audience(): void
    {
        $department = Department::factory()->create();
        $this->staff->update(['department_id' => $department->id]);
        $pending = User::factory()->pendingApproval()->create(['department_id' => $department->id]);
        $optedOut = User::factory()->create(['department_id' => $department->id]);
        $optedOut->profile()->create(['notification_preferences' => ['announcements' => false]]);
        $this->actingAs($this->admin);
        $start = now(config('wellpoint.display_timezone'))->startOfMinute();
        foreach (['public-news' => -10, 'future-news' => 5, 'draft-news' => -2, 'past-news' => -30] as $title => $minutes) {
            $this->post(route('admin.announcements.save'), [
                'title' => $title, 'body' => 'คำอธิบาย', 'is_published' => $title === 'draft-news' ? 0 : 1,
                'publish_at' => $start->addMinutes($minutes)->format('Y-m-d\TH:i'),
                'expires_at' => $title === 'past-news' ? $start->subMinute()->format('Y-m-d\TH:i') : null,
            ])->assertRedirect()->assertSessionHasNoErrors();
        }
        $id = DB::table('project_announcements')->where('title', 'draft-news')->value('id');
        $this->get(route('admin.announcements', ['edit' => $id]))->assertOk()->assertSee('draft-news');
        $this->post(route('admin.broadcast.send'), ['audience' => 'department', 'department_id' => $department->id, 'confirm' => 1, 'message' => 'news-123'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(1, $this->staff->notifications()->count());
        foreach ([$this->admin, $pending, $optedOut] as $other) {
            $this->assertSame(0, $other->notifications()->count());
        }
        $this->actingAs($this->staff)->get(route('announcements.index', ['edit' => $id]))->assertOk()
            ->assertSee('public-news')->assertDontSee(['draft-news', 'future-news', 'past-news']);
    }

    public function test_only_owner_and_managers_can_see_ticket_and_owner_cannot_close_it(): void
    {
        $this->actingAs($this->staff)->post(route('tickets.submit'), ['subject' => 'ปัญหาส่วนตัว', 'body' => 'ข้อมูลส่วนตัว'])->assertSessionHasNoErrors();
        $id = DB::table('support_tickets')->value('id');
        $reply = ['status' => 'resolved', 'reply' => 'แก้ไขเรียบร้อย'];
        $this->post(route('admin.tickets.respond', $id), $reply)->assertForbidden();
        $this->actingAs(User::factory()->create()->assignRole('staff'))->get(route('tickets.index'))->assertDontSee('ข้อมูลส่วนตัว');
        $this->actingAs($this->admin)->get(route('admin.tickets'))->assertOk()->assertSee('ข้อมูลส่วนตัว');
        $this->post(route('admin.tickets.respond', $id), $reply)->assertRedirect()->assertSessionHasNoErrors();
        $this->post(route('admin.tickets.respond', $id), $reply)->assertNotFound();
        $this->actingAs($this->staff)->get(route('tickets.index'))->assertOk()->assertSee('แก้ไขเรียบร้อย');
    }
}
