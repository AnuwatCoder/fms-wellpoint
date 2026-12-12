<?php

namespace Tests\Feature;

use App\Models\PointWallet;
use App\Models\Reward;
use App\Models\RewardRedemption;
use App\Models\User;
use App\Services\ActivityService;
use App\Services\ChallengeService;
use App\Services\LeaderboardService;
use App\Services\ProjectQr;
use App\Services\RewardService;
use Database\Seeders\DemoSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

class DemoSeederTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Queue::fake();
    }

    public function test_demo_covers_member_and_admin_workflows_and_repeated_seeding_preserves_changes(): void
    {
        $this->travelTo('2026-12-12 03:15:00');
        $this->seed(DemoSeeder::class);
        $this->assertDatabaseCount('users', 11);
        $staff = User::whereEmail('staff@demo.test')->firstOrFail();
        $admin = User::whereEmail('admin@demo.test')->firstOrFail();
        $this->assertTrue($staff->hasVerifiedEmail());
        $this->assertTrue($admin->hasRole('admin'));
        $this->assertTrue(User::whereEmail('super@demo.test')->firstOrFail()->hasRole('super-admin'));
        $this->assertDatabaseHas('users', ['email' => 'verify@demo.test', 'email_verified_at' => null]);
        $this->assertDatabaseHas('users', ['email' => 'suspended@demo.test', 'status' => 'suspended']);
        $this->assertSame(30, $staff->stepRecords()->count());
        $this->assertTrue($staff->walkingSessions()->exists());
        $this->assertTrue($staff->readNotifications()->exists());
        $this->assertTrue($staff->unreadNotifications()->exists());
        $this->assertCount(3, app(LeaderboardService::class)->departments());
        $this->assertCount(4, app(LeaderboardService::class)->individuals());
        $this->assertDatabaseCount('account_deletion_requests', 1);
        $this->assertDatabaseCount('fraud_alerts', 1);

        foreach (['low', 'medium', 'high'] as $level) {
            $this->assertDatabaseHas('step_evidences', ['status' => 'pending', 'risk_level' => $level]);
        }
        foreach (['approved', 'rejected', 'pending'] as $status) {
            $this->assertDatabaseHas('activity_submissions', ['status' => $status]);
        }
        foreach (array_keys(ActivityService::MODES) as $mode) {
            $this->assertDatabaseHas('health_activities', ['status' => 'published', 'evidence_type' => $mode]);
        }
        foreach (array_keys(ChallengeService::METRICS) as $metric) {
            $this->assertDatabaseHas('challenges', ['metric' => $metric, 'status' => 'published']);
        }
        $this->assertDatabaseHas('challenge_progress', ['progress_percent' => 100]);
        $this->assertDatabaseHas('user_badges', ['user_id' => $staff->id]);
        foreach (['earn', 'adjustment', 'bonus', 'redeem'] as $type) {
            $this->assertDatabaseHas('point_transactions', ['type' => $type, 'user_id' => $staff->id]);
        }
        foreach (PointWallet::all() as $wallet) {
            $this->assertSame($wallet->available_points, (int) $wallet->transactions()->sum('amount'));
        }

        foreach (['dashboard', 'steps.walking', 'steps.evidence', 'activities.index', 'challenges.index', 'rewards.index', 'notices.index', 'leaderboard'] as $page) {
            $this->actingAs($staff)->get(route($page))->assertOk();
        }
        $this->actingAs($admin)->get(route('admin.evidences'))->assertOk();
        foreach (['categories', 'activities', 'challenges', 'badges', 'rewards'] as $section) {
            $this->get(route('project.admin', $section))->assertOk();
        }

        $files = Storage::disk('local')->allFiles();
        $this->assertCount(56, $files);
        $photo = $staff->stepEvidences()->where('status', 'pending')->sole();
        $this->assertSame($photo->file_sha256, hash('sha256', Storage::disk('local')->get($photo->file_path)));
        $this->artisan('wellpoint:prune-evidence --days=90')->expectsOutput('step_evidences = 1')->assertSuccessful();

        $pickup = RewardRedemption::where('status', 'approved')->sole();
        app(RewardService::class)->collect($admin, ProjectQr::pickup($pickup));
        $count = DB::table('point_transactions')->count();
        $this->seed(DemoSeeder::class);
        $this->assertSame('collected', $pickup->refresh()->status);
        $this->assertDatabaseCount('point_transactions', $count);
        $this->assertDatabaseCount('reward_redemptions', 2);
        $this->assertSame($files, Storage::disk('local')->allFiles());
        $this->assertSame($staff->password, $staff->fresh()->password);
        Queue::assertNothingPushed();
    }

    public function test_a_late_conflict_rolls_back_demo_rows_and_only_removes_new_files(): void
    {
        $this->travelTo('2027-06-01 07:00:00');
        Storage::disk('local')->put('existing.txt', 'keep');
        Reward::create(['sku' => 'DEMO-CUP', 'name' => 'existing', 'points_cost' => 30, 'stock_quantity' => 2]);
        try {
            $this->seed(DemoSeeder::class);
            $this->fail('Expected SKU collision.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('DEMO-CUP', $e->getMessage());
        }
        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('point_transactions', 0);
        $this->assertDatabaseCount('system_settings', 0);
        $this->assertDatabaseHas('rewards', ['sku' => 'DEMO-CUP', 'name' => 'existing']);
        $this->assertSame(['existing.txt'], Storage::disk('local')->allFiles());
    }

    public function test_production_rejects_demo_before_creating_any_data(): void
    {
        $this->app->detectEnvironment(fn () => 'production');
        try {
            app(DemoSeeder::class)->run();
            $this->fail('Demo seeding should be blocked.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('local and testing', $exception->getMessage());
        }
        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('system_settings', 0);
    }
}
