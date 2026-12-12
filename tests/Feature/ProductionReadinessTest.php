<?php

namespace Tests\Feature;

use App\Actions\Steps\ReviewStepEvidence;
use App\Jobs\RecordWorkerHeartbeat;
use App\Models\ActivityCategory;
use App\Models\ActivitySubmission;
use App\Models\HealthActivity;
use App\Models\PointTransaction;
use App\Models\StepEvidence;
use App\Models\User;
use App\Services\EvidenceLifecycle;
use App\Services\ProjectNotice;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class ProductionReadinessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        config(['wellpoint.evidence.retention_days' => null]);
        $this->seed(RolePermissionSeeder::class);
    }

    public function test_web_responses_have_private_headers_and_suspended_sessions_are_ended(): void
    {
        $member = User::factory()->create()->assignRole('staff');
        $response = $this->actingAs($member)->get('/rewards');
        $response->assertOk()->assertHeader('X-Frame-Options', 'DENY')->assertHeader('Referrer-Policy', 'no-referrer');
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->assertTrue(Str::isUuid($response->headers->get('X-Request-ID')));
        $member->update(['status' => 'suspended']);
        $this->post('/challenges/refresh')->assertForbidden();
        $this->assertGuest();
    }

    public function test_reviewers_cannot_approve_their_own_steps_even_with_super_admin_permissions(): void
    {
        $owner = User::factory()->create()->assignRole('super-admin');
        $row = StepEvidence::factory()->for($owner)->create();
        try {
            app(ReviewStepEvidence::class)->approve($owner, $row);
            $this->fail('Expected rejection');
        } catch (HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
        }
        $this->assertDatabaseCount('point_transactions', 0);
        $this->assertDatabaseHas('step_evidences', ['id' => $row->id, 'status' => 'pending']);
    }

    public function test_retention_has_a_preview_and_limits_deletion_to_old_reviewed_images(): void
    {
        $member = User::factory()->create()->assignRole('staff');
        $path = "step-evidences/{$member->id}/2026-01/old.jpg";
        $activityPath = "activities/{$member->id}/old.webp";
        $pendingPath = "step-evidences/{$member->id}/2026-01/pending.jpg";
        $recentPath = "step-evidences/{$member->id}/2026-02/recent.jpg";
        $old = StepEvidence::factory()->for($member)->approved()->create([
            'reviewed_at' => now()->subDays(31), 'file_path' => $path, 'ocr_payload' => ['text' => 'sample'],
        ]);
        StepEvidence::factory()->for($member)->create(['file_path' => $pendingPath, 'created_at' => now()->subYear()]);
        StepEvidence::factory()->for($member)->approved()->create(['file_path' => $recentPath]);
        $category = ActivityCategory::create(['name' => 'Test', 'slug' => 'test']);
        $activity = HealthActivity::create(['activity_category_id' => $category->id, 'name' => 'Test', 'slug' => 'test', 'evidence_type' => 'photo']);
        $image = ActivitySubmission::create([
            'health_activity_id' => $activity->id, 'user_id' => $member->id, 'idempotency_key' => (string) Str::uuid(),
            'evidence_path' => $activityPath, 'status' => 'rejected', 'reviewed_at' => now()->subDays(33), 'submitted_at' => now()->subDays(34),
        ]);
        foreach ([$path, $activityPath, $pendingPath, $recentPath] as $file) {
            Storage::disk('local')->put($file, 'test');
        }
        $this->artisan('wellpoint:prune-evidence --apply')->assertFailed();
        $this->artisan('wellpoint:prune-evidence --days=30')->expectsOutput('step_evidences = 1')->expectsOutput('activity_submissions = 1')->assertSuccessful();
        config(['wellpoint.evidence.retention_days' => 30]);
        $this->artisan('wellpoint:prune-evidence --days=1 --apply')->assertFailed();
        Storage::disk('local')->assertExists([$path, $activityPath]);
        $this->artisan('wellpoint:prune-evidence --apply')->assertSuccessful();
        $this->artisan('wellpoint:prune-evidence --apply')->expectsOutput('step_evidences = 0')->assertSuccessful();
        Storage::disk('local')->assertMissing([$path, $activityPath]);
        Storage::disk('local')->assertExists([$pendingPath, $recentPath]);
        $this->assertNull($old->refresh()->ocr_payload);
        $this->assertNull($old->original_name);
        $this->assertSame(7000, $old->confirmed_steps);
        $this->assertNull($image->refresh()->evidence_path);
        $this->assertDatabaseCount('evidence_file_deletions', 0);
        $this->assertDatabaseCount('audit_logs', 2);
        $this->actingAs($member)->get(URL::temporarySignedRoute('steps.evidence.file', now()->addMinutes(1), ['evidence' => $old->id]))->assertNotFound();
        $this->get('/steps/evidence')->assertOk()->assertSee('ลบภาพแล้ว');
    }

    public function test_failed_or_unexpected_paths_never_delete_other_private_files(): void
    {
        Storage::disk('local')->put('elsewhere/private.jpg', 'keep');
        DB::table('evidence_file_deletions')->insert(['path' => 'elsewhere/private.jpg']);
        $this->artisan('wellpoint:purge-files')->assertFailed();
        Storage::disk('local')->assertExists('elsewhere/private.jpg');
        $this->assertDatabaseCount('evidence_file_deletions', 1);
    }

    public function test_deletion_keeps_a_retryable_outbox_and_clears_notifications(): void
    {
        $member = User::factory()->create()->assignRole('staff');
        $path = "step-evidences/{$member->id}/2026-12/proof.jpg";
        StepEvidence::factory()->for($member)->create(['file_path' => $path]);
        Storage::disk('local')->put($path, 'test');
        app(ProjectNotice::class)->send($member->id, 'activities', 'sample');
        DB::beginTransaction();
        app(EvidenceLifecycle::class)->deleteOrRequestReview($member);
        DB::rollBack();
        $this->assertModelExists($member);
        $this->assertDatabaseCount('evidence_file_deletions', 0);
        Livewire::actingAs($member)->test('pages::settings.delete-user-modal')->set('password', 'password')->call('deleteUser')->assertRedirect('/');
        $this->assertDatabaseCount('notifications', 0);
        $this->assertDatabaseCount('evidence_file_deletions', 1);
        $this->artisan('wellpoint:purge-files')->assertSuccessful();
        Storage::disk('local')->assertMissing($path);
        $this->assertDatabaseCount('evidence_file_deletions', 0);
    }

    public function test_ledger_deletion_is_routed_to_review_and_repeats_return_the_same_request(): void
    {
        $member = User::factory()->create();
        $entry = PointTransaction::factory()->for($member)->create();
        for ($i = 0; $i < 2; $i++) {
            Livewire::actingAs($member)->test('pages::settings.delete-user-modal')->set('password', 'password')->call('deleteUser')->assertHasErrors('password');
        }
        $this->assertModelExists($entry);
        $this->assertAuthenticatedAs($member);
        $id = DB::table('account_deletion_requests')->sole()->id;
        $this->artisan("wellpoint:privacy-requests --resolve=$id")->assertFailed();
        $this->artisan("wellpoint:privacy-requests --resolve=$id --reference=T-1")->assertSuccessful();
        $this->assertDatabaseHas('account_deletion_requests', ['reference' => 'T-1']);
        $this->assertModelExists($member);
    }

    public function test_monitoring_detects_missing_production_configuration_and_stale_jobs(): void
    {
        RecordWorkerHeartbeat::dispatchSync();
        $this->assertTrue(Cache::has('wellpoint:worker'));
        $this->artisan('wellpoint:health')->assertSuccessful();
        $this->artisan('wellpoint:health --production')->assertFailed();
        DB::table('evidence_file_deletions')->insert(['path' => 'activities/1/old.jpg', 'created_at' => now()->subHour()]);
        $this->artisan('wellpoint:health')->assertFailed();
    }
}
