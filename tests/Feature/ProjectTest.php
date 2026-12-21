<?php

namespace Tests\Feature;

use App\Actions\Points\RecalculateDailyWellPoints;
use App\Jobs\SendWellPointPush;
use App\Models\ActivityCategory;
use App\Models\ActivitySubmission;
use App\Models\Badge;
use App\Models\Challenge;
use App\Models\ChallengeParticipant;
use App\Models\Department;
use App\Models\HealthActivity;
use App\Models\PointWallet;
use App\Models\PushSubscription;
use App\Models\Reward;
use App\Models\RewardRedemption;
use App\Models\StepRecord;
use App\Models\User;
use App\Services\ChallengeService;
use App\Services\ProjectNotice;
use App\Services\ProjectQr;
use Database\Seeders\RolePermissionSeeder;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Minishlink\WebPush\VAPID;
use Minishlink\WebPush\WebPush;
use Tests\TestCase;

class ProjectTest extends TestCase
{
    use RefreshDatabase;

    private User $staff;

    private User $admin;

    private ActivityCategory $category;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $this->staff = User::factory()->create()->assignRole('staff');
        $this->admin = User::factory()->create()->assignRole('admin');
        $this->category = ActivityCategory::create(['name' => 'สุขภาพ', 'slug' => 'health']);
        $this->travelTo(now()->parse('2027-02-01 16:30:00 UTC'));
    }

    private function activity(string $mode): HealthActivity
    {
        return HealthActivity::create(['activity_category_id' => $this->category->id, 'slug' => $mode, 'name' => 'ออกกำลัง', 'points' => 4,
            'frequency' => 'daily', 'evidence_type' => $mode, 'approval_mode' => 'automatic', 'status' => 'published', 'configuration' => ['minimum_steps' => 5000]]);
    }

    private function challenge(string $metric = 'verified_steps', string $scope = 'individual', int $target = 5000): Challenge
    {
        return Challenge::create(['slug' => (string) Str::uuid(), 'name' => 'ภารกิจเดิน', 'metric' => $metric, 'scope_type' => $scope, 'target_value' => $target,
            'period_type' => 'weekly', 'bonus_points' => 8, 'starts_at' => now()->subDays(3), 'ends_at' => now()->addDays(3), 'status' => 'published']);
    }

    public function test_member_and_admin_pages_and_permissions(): void
    {
        $this->get('/activities')->assertRedirect(route('login'));
        $guest = User::factory()->create();
        foreach (['activities', 'rewards', 'challenges'] as $path) {
            $this->actingAs($guest)->get('/'.$path)->assertForbidden();
            $this->actingAs($this->staff)->get('/'.$path)->assertOk();
        }
        $this->actingAs($guest)->post('/activities/1')->assertForbidden();
        $this->post('/challenges/1')->assertForbidden();
        $this->post('/rewards/1')->assertForbidden();
        $this->actingAs($this->staff)->post('/admin/project/rewards/collect')->assertForbidden();
        $this->post('/admin/project/activities/participations')->assertForbidden();
        $this->post('/admin/project/review/1')->assertForbidden();
        foreach (['categories', 'activities', 'challenges', 'badges', 'rewards'] as $section) {
            $this->actingAs($this->staff)->get('/admin/project/'.$section)->assertForbidden();
            $this->post('/admin/project/'.$section)->assertForbidden();
            $this->actingAs($this->admin)->get('/admin/project/'.$section)->assertOk();
        }
        $this->actingAs($this->staff)->get('/notifications')->assertOk();
        $this->get('/dashboard')->assertOk()->assertSee('กิจกรรมสุขภาพ');
    }

    public function test_catalogue_creation_editing_and_business_dates(): void
    {
        $this->actingAs($this->admin)->post('/admin/project/categories', ['name' => 'วิ่ง', 'is_active' => 1])->assertSessionHasNoErrors();
        $this->post('/admin/project/categories/'.$this->category->id, ['name' => 'ปิด', 'is_active' => 0])->assertSessionHasNoErrors();
        $this->assertFalse($this->category->refresh()->is_active);
        $this->post('/admin/project/activities', [
            'activity_category_id' => $this->category->id, 'name' => 'เดินเล่น', 'points' => 1, 'approval_mode' => 'automatic', 'frequency' => 'daily',
            'evidence_type' => 'photo', 'status' => 'published', 'starts_at' => '2027-02-01', 'ends_at' => '2027-02-02',
        ])->assertSessionHasNoErrors();
        $activity = HealthActivity::sole();
        $this->assertSame('manual', $activity->approval_mode);
        $this->assertSame('2027-01-31 17:00:00', $activity->starts_at->toDateTimeString());
        $this->get('/admin/project/activities?edit='.$activity->id)->assertOk()->assertSee('เดินเล่น');
        $this->post('/admin/project/challenges', ['name' => 'ท้าทาย', 'scope_type' => 'individual', 'period_type' => 'weekly', 'metric' => 'activity_count',
            'target_value' => 1, 'bonus_points' => 2, 'status' => 'published', 'starts_at' => '2027-02-01'])->assertSessionHasNoErrors();
        $this->assertSame('2027-02-07 16:59:59', Challenge::sole()->ends_at->toDateTimeString());
        $this->post('/admin/project/badges', ['name' => 'เหรียญทอง', 'metric' => 'completed_challenges', 'target' => 1, 'is_active' => 1])->assertSessionHasNoErrors();
        $this->post('/admin/project/rewards', ['name' => 'เสื้อ', 'points_cost' => 10, 'stock_quantity' => 1, 'is_active' => 1])->assertSessionHasNoErrors();
        $this->post('/admin/project/rewards/'.Reward::sole()->id, ['name' => 'เสื้อ', 'previous_stock' => 2, 'points_cost' => 10, 'stock_quantity' => 2])->assertSessionHasErrors('stock_quantity');
        $this->actingAs($this->staff)->get('/activities')->assertDontSee('เดินเล่น');
        $this->post('/activities/'.$activity->id, ['request_id' => Str::uuid()->toString()])->assertSessionHasErrors('activity');
    }

    public function test_admin_can_open_a_category_and_filter_its_activities_before_editing(): void
    {
        $activity = $this->activity('step_count');
        $this->activity('photo')->update(['status' => 'draft']);
        $other = ActivityCategory::create(['name' => 'เรียนรู้', 'slug' => 'learning', 'is_active' => false]);
        $this->activity('manual_check_in')->update(['activity_category_id' => $other->id]);

        $this->actingAs($this->admin)->get('/admin/project/categories?filter=active')
            ->assertOk()->assertSee('2 กิจกรรม')->assertDontSee('เรียนรู้')
            ->assertSee(route('project.admin', ['activities', 'category' => $this->category->id]));
        $filters = ['q' => 'ออกกำลัง', 'filter' => 'published', 'category' => $this->category->id];
        $edit = route('project.admin', ['activities', 'edit' => $activity->id, ...$filters]);
        $this->get(route('project.admin', ['activities', ...$filters]))
            ->assertOk()->assertSee('พบ 1 รายการ')->assertSee('ก้าวที่ยืนยันวันนี้')->assertSee($edit);
        $this->get($edit)->assertOk()->assertSee('จำนวนก้าวขั้นต่ำ');
        $this->post(route('project.save', ['activities', $activity->id, ...$filters]), [
            'activity_category_id' => $this->category->id, 'name' => 'ออกกำลัง', 'points' => 4,
            'frequency' => 'daily', 'evidence_type' => 'step_count', 'approval_mode' => 'automatic',
            'minimum_steps' => 7000, 'status' => 'published',
        ])->assertRedirect(route('project.admin', ['activities', ...$filters]));
        $this->assertSame(7000, $activity->refresh()->configuration['minimum_steps']);
    }

    public function test_review_queue_search_and_risk_filters_do_not_expose_self_review_controls(): void
    {
        $activity = $this->activity('admin_confirmation');
        foreach ([$this->staff, $this->admin] as $user) {
            $this->actingAs($user)->post('/activities/'.$activity->id, ['request_id' => (string) Str::uuid()])
                ->assertSessionHasNoErrors();
        }
        $own = ActivitySubmission::query()->where('user_id', $this->admin->id)->sole();
        $other = ActivitySubmission::query()->where('user_id', $this->staff->id)->sole();
        $other->update(['risk_level' => 'high']);

        $this->get('/admin/project/activities?tab=reviews')
            ->assertOk()->assertSee('รอผู้ดูแลคนอื่นตรวจสอบ')
            ->assertDontSee(route('project.review', $own))->assertSee(route('project.review', $other));
        $this->get(route('project.admin', ['activities', 'tab' => 'reviews', 'filter' => 'high', 'q' => $this->staff->name]))
            ->assertOk()->assertSee('พบ 1 รายการ')->assertSee(route('project.review', $other));
        $this->get(route('project.admin', ['activities', 'tab' => 'reviews', 'filter' => 'low', 'q' => $this->staff->name]))
            ->assertOk()->assertSee('ไม่พบรายการที่ตรงกับตัวกรอง');
    }

    public function test_admin_can_record_an_approved_members_activity_once(): void
    {
        $activity = $this->activity('manual_check_in');
        $pending = User::factory()->pendingApproval()->create()->assignRole('staff');
        $url = route('project.participations.store');
        $requestId = (string) Str::uuid();
        $payload = [
            'request_id' => $requestId,
            'member_id' => $this->staff->id,
            'health_activity_id' => $activity->id,
            'note' => 'ผู้ดูแลยืนยันจากรายชื่อหน้างาน',
        ];

        $this->actingAs($this->admin)->get(route('project.admin', [
            'activities',
            'participation' => 1,
            'member' => $this->staff->id,
        ]))->assertOk()->assertSee($this->staff->name)->assertSee($activity->name)->assertSee($url)
            ->assertDontSee($pending->name);
        $this->post($url)->assertSessionHasErrors(['request_id', 'member_id', 'health_activity_id']);
        $this->post($url, [...$payload, 'member_id' => $this->admin->id])->assertNotFound();
        $this->post($url, [...$payload, 'member_id' => $pending->id])->assertNotFound();

        $this->post($url, $payload)->assertRedirect(route('project.admin', [
            'section' => 'activities',
            'participation' => 1,
            'member' => $this->staff->id,
        ]))->assertSessionHasNoErrors();
        $this->post($url, $payload)->assertSessionHasNoErrors();

        $submission = ActivitySubmission::query()->sole();
        $this->assertSame('approved', $submission->status);
        $this->assertSame($this->admin->id, $submission->reviewed_by);
        $this->assertSame('admin_confirmation', $submission->submission_data['mode']);
        $this->assertSame($this->admin->id, $submission->submission_data['recorded_by']);
        $this->assertSame('ผู้ดูแลยืนยันจากรายชื่อหน้างาน', $submission->review_note);
        $this->assertDatabaseCount('activity_submissions', 1);
        $this->assertDatabaseCount('point_transactions', 1);
        $this->assertDatabaseHas('point_wallets', ['user_id' => $this->staff->id, 'available_points' => 4]);
        $this->assertDatabaseHas('audit_logs', ['user_id' => $this->admin->id, 'event' => 'activity.approved']);

        $this->post($url, [...$payload, 'request_id' => (string) Str::uuid()])->assertSessionHasErrors('activity');
        $this->assertDatabaseCount('activity_submissions', 1);
        $this->assertDatabaseCount('point_transactions', 1);

        $activity->update(['status' => 'archived']);
        $this->post($url, [...$payload, 'request_id' => (string) Str::uuid()])->assertSessionHasErrors('activity');
        $this->assertDatabaseCount('activity_submissions', 1);
    }

    public function test_challenges_with_participants_allow_description_and_status_edits_but_keep_existing_rules(): void
    {
        $item = $this->challenge();
        $this->actingAs($this->staff)->post('/challenges/'.$item->id)->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->get('/admin/project/challenges?filter=published')
            ->assertOk()->assertSee('ผู้เข้าร่วม 1 คน');
        $this->get('/admin/project/challenges?edit='.$item->id)
            ->assertOk()->assertSee('มีผู้เข้าร่วมแล้ว')->assertSeeHtml('<fieldset disabled');

        $fields = ['name' => 'เดินสะสม', 'description' => 'ภารกิจรายสัปดาห์', 'status' => 'completed'];
        $url = '/admin/project/challenges/'.$item->id;
        $this->post($url, $fields)->assertSessionHasNoErrors();
        $this->assertSame('completed', $item->refresh()->status);
        $this->assertSame('ภารกิจรายสัปดาห์', $item->description);
        $this->post($url, [
            ...$fields, 'period_type' => 'weekly', 'scope_type' => 'individual', 'metric' => 'verified_steps',
            'target_value' => 1, 'bonus_points' => 8, 'starts_at' => '2027-01-29',
        ])->assertSessionHasErrors('challenge');
        $this->assertSame(5000, $item->refresh()->target_value);
    }

    public function test_badge_inventory_shows_the_criteria_and_number_of_recipients(): void
    {
        $badge = Badge::create(['key' => 'streak', 'name' => 'เดินทุกวัน', 'is_active' => true,
            'rule_configuration' => ['metric' => 'streak_days', 'target' => 7]]);
        $badge->awards()->create(['user_id' => $this->staff->id, 'awarded_at' => now()]);
        $this->actingAs($this->admin)->get('/admin/project/badges?filter=active')
            ->assertOk()->assertSee('วันเดินต่อเนื่อง · 7')->assertSee('1 คน');
        $this->get('/admin/project/badges?filter=inactive')->assertOk()->assertDontSee('เดินทุกวัน');
        $this->get('/admin/project/badges?edit='.$badge->id)->assertOk()->assertSee('เกณฑ์รับเหรียญ');
    }

    public function test_challenges_and_badges_paginate_independently_and_keep_the_earned_total(): void
    {
        foreach (range(1, 16) as $number) {
            $this->challenge()->update(['name' => sprintf('Challenge %02d', $number)]);
            $badge = Badge::create([
                'key' => "badge-{$number}", 'name' => sprintf('Badge %02d', $number),
                'rule_configuration' => ['metric' => 'streak_days', 'target' => $number],
            ]);
        }
        $badge->awards()->create(['user_id' => $this->staff->id, 'awarded_at' => now()]);
        $badge->update(['is_active' => false]);

        $this->actingAs($this->staff)->get(route('challenges.index', ['page' => 2]))
            ->assertOk()->assertSee('Challenge 16')->assertDontSee('Challenge 01')
            ->assertSeeInOrder(['เหรียญของฉัน · 1', 'Badge 16', 'Badge 01', 'Badge 14'])
            ->assertDontSee('Badge 15')->assertSee('page=2&badges=2#badges');
        $this->get(route('challenges.index', ['page' => 2, 'badges' => 2]))
            ->assertOk()->assertSee(['Challenge 16', 'เหรียญของฉัน · 1', 'Badge 15'])
            ->assertDontSee(['Badge 16', 'Badge 14']);
    }

    public function test_automatic_activity_same_request_repeat_period_cap_and_bangkok_midnight(): void
    {
        $item = $this->activity('manual_check_in');
        $item->update(['maximum_points' => 6]);
        $payload = ['request_id' => (string) Str::uuid(), 'points' => 900];
        $url = '/activities/'.$item->id;
        $this->actingAs($this->staff)->post($url, $payload)->assertSessionHasNoErrors();
        $this->post($url, $payload)->assertSessionHasNoErrors();
        $this->post($url, ['request_id' => (string) Str::uuid()])->assertSessionHasErrors('activity');
        $this->assertDatabaseCount('point_transactions', 1);
        $this->travel(31)->minutes();
        $this->post($url, ['request_id' => (string) Str::uuid()])->assertSessionHasNoErrors();
        $this->assertSame(6, PointWallet::sole()->available_points);
        $this->travel(1)->day();
        $this->post($url, ['request_id' => (string) Str::uuid()])->assertSessionHasErrors('activity');
        $this->assertDatabaseCount('activity_submissions', 2);
        $this->get('/activities')->assertOk()->assertSee('อนุมัติ +2');
    }

    public function test_qr_steps_and_confirmation_require_server_evidence_and_independent_review(): void
    {
        $qr = $this->activity('qr_code');
        $step = $this->activity('step_count');
        $manual = $this->activity('admin_confirmation');
        $this->actingAs($this->staff)->get('/activities')->assertOk()->assertDontSee(ProjectQr::activity($qr));
        $this->post('/activities/'.$qr->id, ['request_id' => (string) Str::uuid(), 'code' => 'invalid'])->assertSessionHasErrors('code');
        $this->post('/activities/'.$qr->id, ['request_id' => (string) Str::uuid(), 'code' => ProjectQr::activity($qr)])->assertSessionHasNoErrors();
        $this->post('/activities/'.$step->id, ['request_id' => (string) Str::uuid(), 'steps' => 50000])->assertSessionHasErrors('steps');
        StepRecord::factory()->for($this->staff)->create();
        $this->post('/activities/'.$step->id, ['request_id' => (string) Str::uuid()])->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post('/activities/'.$manual->id, ['request_id' => (string) Str::uuid()])->assertSessionHasNoErrors();
        $row = ActivitySubmission::where('status', 'pending')->sole();
        $this->post('/admin/project/review/'.$row->id, ['decision' => 'approved'])->assertForbidden();
        $this->get('/admin/project/activities')->assertOk()->assertSee(ProjectQr::activity($qr));
        $this->assertSame(8, PointWallet::sole()->available_points);
    }

    public function test_photo_is_private_signed_reviewable_and_paid_once(): void
    {
        Storage::fake('local');
        $url = '/activities/'.$this->activity('photo')->id;
        $this->actingAs($this->staff)->post($url, ['request_id' => (string) Str::uuid(), 'photo' => UploadedFile::fake()->create('bad.txt')])->assertSessionHasErrors('photo');
        $this->post($url, ['request_id' => (string) Str::uuid(), 'photo' => UploadedFile::fake()->image('walk.png')])->assertSessionHasNoErrors();
        $row = ActivitySubmission::sole();
        $this->assertSame('pending', $row->status);
        Storage::disk('local')->assertExists($row->evidence_path);
        $this->get('/activities')->assertOk()->assertSee('ดูภาพของฉัน');
        $signed = URL::temporarySignedRoute('activities.file', now()->addMinutes(5), ['submission' => $row->id]);
        $this->get('/activities/files/'.$row->id)->assertForbidden();
        $this->get($signed)->assertOk();
        $this->actingAs(User::factory()->create())->get($signed)->assertForbidden();
        $this->actingAs($this->admin)->get($signed)->assertOk();
        $this->get('/admin/project/activities')->assertOk()->assertSee(route('project.admin', ['activities', 'tab' => 'reviews']));
        $this->get('/admin/project/activities?tab=reviews')->assertOk()->assertSee('เปิดดูภาพหลักฐาน')
            ->assertSeeHtml('aria-haspopup="dialog"')->assertSeeHtml('data-modal="evidence-preview"');
        $review = '/admin/project/review/'.$row->id;
        $this->post($review, ['decision' => 'rejected'])->assertSessionHasErrors('note');
        $this->post($review, ['decision' => 'approved'])->assertSessionHasNoErrors();
        $this->post($review, ['decision' => 'approved'])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('point_transactions', 1);
        $this->assertSame(4, PointWallet::sole()->available_points);
        $this->travel(6)->minutes();
        $this->get($signed)->assertForbidden();
    }

    public function test_step_approval_advances_progress_and_awards_bonus_and_badge_once(): void
    {
        $challenge = $this->challenge();
        Badge::create(['key' => 'first', 'name' => 'สำเร็จครั้งแรก', 'rule_configuration' => ['metric' => 'completed_challenges', 'target' => 1]]);
        $this->actingAs($this->staff)->post('/challenges/'.$challenge->id)->assertSessionHasNoErrors();
        $record = StepRecord::factory()->for($this->staff)->create();
        app(RecalculateDailyWellPoints::class)->handle($record);
        $this->post('/challenges/'.$challenge->id)->assertSessionHasNoErrors();
        $this->post('/challenges/refresh')->assertSessionHasNoErrors();
        $this->assertDatabaseCount('challenge_progress', 1);
        $this->assertDatabaseHas('challenge_progress', ['current_value' => 7000, 'progress_percent' => 100]);
        $this->assertDatabaseCount('user_badges', 1);
        $this->assertDatabaseCount('point_transactions', 1);
        $this->assertSame(8, PointWallet::sole()->available_points);
        $this->get('/challenges')->assertOk()->assertSee('สำเร็จครั้งแรก');
        $this->get('/notifications')->assertOk()->assertSee('ได้รับเหรียญ');
        $this->actingAs($this->admin)->post('/notifications/read');
        $this->assertSame(2, $this->staff->unreadNotifications()->count());
        $this->actingAs($this->staff)->post('/notifications/read');
        $this->assertSame(0, $this->staff->unreadNotifications()->count());
    }

    public function test_teams_and_departments_only_pool_their_own_participants_and_approved_metrics(): void
    {
        $service = app(ChallengeService::class);
        $department = Department::factory()->create();
        $team = $this->challenge('verified_steps', 'team', 10000);
        $group = $this->challenge('streak_days', 'department', 2);
        $this->actingAs($this->staff)->post('/challenges/'.$group->id)->assertSessionHasErrors('challenge');
        $this->post('/challenges/'.$team->id)->assertSessionHasErrors('team');
        foreach ([$this->staff, $this->admin] as $i => $member) {
            $member->update(['department_id' => $department->id]);
            StepRecord::factory()->for($member)->create(['activity_date' => today()->subDays($i)]);
            $service->join($member, $team->id, 'A');
            $service->join($member, $group->id, null);
        }
        $this->artisan('wellpoint:progress')->assertSuccessful();
        $this->assertSame(4, ChallengeParticipant::where('status', 'completed')->count());
        $this->assertSame(32, (int) PointWallet::sum('available_points'));
        $this->assertDatabaseCount('challenge_progress', 4);
    }

    public function test_reward_inventory_search_and_availability_filters_apply_before_pagination(): void
    {
        foreach ([
            'พร้อมส่ง' => [],
            'หมดสต็อก' => ['stock_quantity' => 0],
            'ปิดชั่วคราว' => ['is_active' => false],
            'เริ่มพรุ่งนี้' => ['available_from' => now()->addDay()],
            'หมดเวลา' => ['available_until' => now()->subDay()],
        ] as $name => $attributes) {
            Reward::create(['sku' => $name, 'name' => 'แก้ว'.$name, 'points_cost' => 10, 'stock_quantity' => 5, ...$attributes]);
        }
        foreach (range(1, 16) as $number) {
            Reward::create(['sku' => "BAG-{$number}", 'name' => "กระเป๋ารุ่น {$number}", 'points_cost' => 25, 'stock_quantity' => 8]);
        }

        $this->actingAs($this->admin)->get(route('project.admin', ['rewards', 'q' => 'แก้ว', 'status' => 'available']))
            ->assertOk()->assertSee('แก้วพร้อมส่ง')->assertSee('พบ 1 รายการ')->assertDontSee('กระเป๋ารุ่น');
        $this->get('/admin/project/rewards?status=empty')->assertOk()->assertSee('แก้วหมดสต็อก')->assertDontSee('แก้วพร้อมส่ง');
        $this->get('/admin/project/rewards?status=inactive')->assertOk()->assertSee('แก้วปิดชั่วคราว')->assertDontSee('แก้วพร้อมส่ง');
        $this->get(route('project.admin', ['rewards', 'q' => 'กระเป๋า', 'status' => 'available', 'page' => 2]))
            ->assertOk()->assertSee('กระเป๋ารุ่น 1')->assertDontSee('แก้วพร้อมส่ง');
    }

    public function test_editing_a_reward_returns_to_the_filtered_inventory_and_keeps_stock_protection(): void
    {
        $item = Reward::create(['sku' => 'BAG', 'name' => 'กระเป๋า', 'points_cost' => 20, 'stock_quantity' => 3]);
        $filters = ['q' => 'กระเป๋า', 'page' => 2];
        $edit = route('project.admin', ['rewards', 'edit' => $item->id, ...$filters]);
        $save = route('project.save', ['rewards', $item->id, ...$filters]);

        $this->actingAs($this->admin)->get('/admin/project/rewards?create=1')->assertOk()->assertSee('ชื่อรางวัล');
        $this->get($edit)->assertOk()->assertSee($save)->assertSeeHtml('name="previous_stock" value="3"');
        $this->post($save, ['name' => 'กระเป๋า', 'points_cost' => 25, 'previous_stock' => 3, 'stock_quantity' => 5, 'is_active' => 1])
            ->assertRedirect(route('project.admin', ['rewards', ...$filters]));
        $this->from($edit)->post($save, ['name' => 'กระเป๋า', 'points_cost' => 25, 'previous_stock' => 3, 'stock_quantity' => 7])
            ->assertSessionHasErrors('stock_quantity');
        $this->withCookie(session()->getName(), session()->getId())->get($edit)
            ->assertOk()->assertSee('โหลดจำนวนล่าสุดแล้ว')->assertSeeHtml('name="previous_stock" value="5"');
        $this->assertSame(5, $item->refresh()->stock_quantity);
    }

    public function test_pickup_search_uses_member_reward_or_short_reference_and_excludes_expired_codes_from_waiting(): void
    {
        $reward = Reward::create(['sku' => 'CUP', 'name' => 'แก้วเก็บความเย็น', 'points_cost' => 5, 'stock_quantity' => 1]);
        $this->staff->update(['name' => 'มะลิ ตัวอย่าง']);
        $references = [];
        foreach (['open', 'expired', 'collected'] as $state) {
            $entry = RewardRedemption::create([
                'user_id' => $this->staff->id, 'reward_id' => $reward->id, 'points_spent' => 5,
                'redemption_code' => (string) Str::uuid(), 'idempotency_key' => (string) Str::uuid(),
                'status' => $state === 'collected' ? 'collected' : 'approved', 'redeemed_at' => now(),
            ]);
            if ($state === 'expired') {
                $entry->expires_at = now()->toImmutable()->subMinute();
                $entry->save();
            }
            $references[$state] = '#'.strtoupper(substr($entry->redemption_code, 0, 8));
        }

        $this->actingAs($this->admin)->get(route('project.admin', ['rewards', 'tab' => 'pickups', 'status' => 'approved', 'q' => 'มะลิ']))
            ->assertOk()->assertSee($references['open'])->assertDontSee($references['expired'])->assertDontSee($references['collected']);
        $this->get(route('project.admin', ['rewards', 'tab' => 'pickups', 'q' => $references['collected']]))
            ->assertOk()->assertSee($references['collected'])->assertDontSee($references['open']);
        $this->get(route('project.admin', ['rewards', 'tab' => 'pickups', 'status' => 'expired', 'q' => 'แก้วเก็บความเย็น']))
            ->assertOk()->assertSee($references['expired'])->assertDontSee($references['open']);
    }

    public function test_redemption_rolls_back_on_insufficient_funds_and_cannot_double_spend_or_reuse_qr(): void
    {
        $reward = Reward::create(['name' => 'แก้วน้ำ', 'sku' => 'CUP', 'points_cost' => 5, 'stock_quantity' => 1]);
        $url = '/rewards/'.$reward->id;
        $payload = ['request_id' => (string) Str::uuid(), 'points_cost' => 5];
        $this->actingAs($this->staff)->post($url, $payload)->assertSessionHasErrors('reward');
        $this->assertDatabaseCount('reward_redemptions', 0);
        $this->assertSame(1, $reward->refresh()->stock_quantity);
        PointWallet::factory()->for($this->staff)->create(['available_points' => 7, 'lifetime_earned_points' => 7]);
        $this->post($url, $payload)->assertSessionHasNoErrors();
        $this->post($url, $payload)->assertSessionHasNoErrors();
        $this->post($url, ['request_id' => (string) Str::uuid(), 'points_cost' => 5])->assertSessionHasErrors('reward');
        $entry = RewardRedemption::sole();
        $code = ProjectQr::pickup($entry);
        $this->assertDatabaseHas('point_wallets', ['available_points' => 2, 'redeemed_points' => 5, 'lifetime_earned_points' => 7]);
        $this->assertDatabaseHas('point_transactions', ['id' => $entry->point_transaction_id, 'amount' => -5, 'balance_after' => 2]);
        $this->assertSame(0, $reward->refresh()->stock_quantity);
        $this->get('/rewards')->assertOk()->assertSee($code);
        $this->actingAs($this->admin)->get('/rewards')->assertDontSee($code);
        $this->get('/admin/project/rewards')->assertOk()->assertDontSee($code);
        $this->post('/admin/project/rewards/collect', ['code' => $code])->assertSessionHasNoErrors();
        $this->post('/admin/project/rewards/collect', ['code' => $code])->assertSessionHasErrors('code');
        $this->assertSame('collected', $entry->refresh()->status);
        $this->assertNull($entry->qr_token_hash);
    }

    public function test_notifications_respect_preferences_and_encrypt_subscriptions(): void
    {
        Queue::fake();
        config(['wellpoint.vapid' => [...VAPID::createVapidKeys(), 'subject' => 'https://example.test']]);
        $url = '/notifications/subscription';
        $data = ['endpoint' => 'https://fcm.googleapis.com/fcm/send/sample', 'keys' => ['p256dh' => VAPID::createVapidKeys()['publicKey'], 'auth' => Str::random(22)]];
        $this->actingAs($this->staff)->postJson($url, ['endpoint' => 'https://example.test/a', 'keys' => $data['keys']])->assertUnprocessable();
        $this->postJson($url, $data)->assertNoContent();
        $this->assertNotSame($data['endpoint'], DB::table('push_subscriptions')->value('endpoint'));
        $this->assertSame($data['endpoint'], PushSubscription::sole()->endpoint);
        $this->actingAs($this->admin)->postJson($url, $data)->assertConflict();
        $this->deleteJson($url, $data)->assertNoContent();
        $this->assertDatabaseCount('push_subscriptions', 1);
        $this->actingAs($this->staff)->post('/notifications/preferences', ['push' => 1, 'rewards' => 1])->assertSessionHasNoErrors();
        app(ProjectNotice::class)->send($this->staff->id, 'activities', 'disabled');
        app(ProjectNotice::class)->send($this->staff->id, 'rewards', 'enabled');
        Queue::assertPushed(SendWellPointPush::class, 1);
        $this->assertDatabaseCount('notifications', 0);
        $this->deleteJson($url, $data)->assertNoContent();
        $this->assertDatabaseCount('push_subscriptions', 0);
    }

    public function test_push_signs_and_encrypts_requests_and_removes_expired_endpoints(): void
    {
        $keys = [...VAPID::createVapidKeys(), 'subject' => 'https://example.test'];
        config(['wellpoint.vapid' => $keys]);
        $this->actingAs($this->staff)->postJson('/notifications/subscription', [
            'endpoint' => 'https://fcm.googleapis.com/fcm/send/fixture',
            'keys' => ['p256dh' => VAPID::createVapidKeys()['publicKey'], 'auth' => Str::random(22)],
        ])->assertNoContent();
        $device = PushSubscription::sole();
        $mock = new MockHandler([new Response(201), new Response(410)]);
        $push = new WebPush(['VAPID' => $keys], [], new Client(['handler' => $mock]));
        $job = new SendWellPointPush($device->id, $this->staff->id, 'rewards');
        $job->handle($push);
        $sent = $mock->getLastRequest();
        $this->assertSame('aes128gcm', $sent->getHeaderLine('Content-Encoding'));
        $this->assertStringStartsWith('vapid t=', $sent->getHeaderLine('Authorization'));
        $this->assertStringNotContainsString('rewards', (string) $sent->getBody());
        $this->assertNotNull($device->refresh()->last_used_at);
        $job->handle($push);
        $this->assertDatabaseCount('push_subscriptions', 0);
    }
}
