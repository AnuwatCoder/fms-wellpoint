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
        $this->get('/admin/project/activities')->assertOk()->assertSee('เปิดดูภาพหลักฐาน');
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
