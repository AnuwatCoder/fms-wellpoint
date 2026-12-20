<?php

namespace Tests\Feature;

use App\Models\Badge;
use App\Models\Challenge;
use App\Models\ChallengeParticipant;
use App\Models\ChallengeProgress;
use App\Models\StepEvidence;
use App\Models\StepRecord;
use App\Models\User;
use App\Models\UserBadge;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class OfflineTest extends TestCase
{
    use LazilyRefreshDatabase;

    private User $member;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $this->member = User::factory()->create()->assignRole('staff');
        Storage::fake('local');
    }

    /** @return array{photo:UploadedFile,owner:string,provider:string,evidenceDate:string,confirmedSteps:int} */
    private function submission(): array
    {
        return [
            'photo' => UploadedFile::fake()->image('steps.png', 640, 960),
            'owner' => $this->member->offlineKey(),
            'provider' => 'other',
            'evidenceDate' => now(config('wellpoint.display_timezone'))->toDateString(),
            'confirmedSteps' => 6123,
        ];
    }

    public function test_snapshot_contains_only_own_recent_display_data_and_live_announcements(): void
    {
        $other = User::factory()->create();
        $date = now(config('wellpoint.display_timezone'))->toDateString();
        StepRecord::factory()->for($other)->create(['activity_date' => $date, 'verified_steps' => 9345]);
        StepRecord::factory()->for($this->member)->create(['activity_date' => $date, 'verified_steps' => 4321]);
        $admin = User::factory()->create()->assignRole('admin');
        $this->actingAs($admin)->post(route('admin.points.adjust', $this->member), [
            'amount' => 90, 'reason' => 'private audit note', 'request_id' => (string) Str::uuid(),
        ])->assertSessionHasNoErrors();
        $challenge = Challenge::create([
            'name' => 'Walk', 'slug' => 'walk', 'metric' => 'verified_steps', 'scope_type' => 'individual',
            'period_type' => 'weekly', 'target_value' => 7000, 'status' => 'published',
            'starts_at' => now()->subDay(), 'ends_at' => now()->addDay(),
        ]);
        $participant = ChallengeParticipant::create(['challenge_id' => $challenge->id, 'user_id' => $this->member->id, 'joined_at' => now()]);
        ChallengeProgress::create(['challenge_participant_id' => $participant->id, 'period_start' => today(), 'current_value' => 123, 'progress_percent' => 1.76, 'calculated_at' => now()]);
        $badge = Badge::create(['key' => 'test', 'name' => 'Walk badge', 'rule_configuration' => ['target' => 1]]);
        UserBadge::create(['user_id' => $this->member->id, 'badge_id' => $badge->id, 'awarded_at' => now()]);
        foreach (['current', 'draft', 'expired', 'future'] as $title) {
            DB::table('project_announcements')->insert([
                'title' => $title, 'body' => 'text', 'is_published' => $title !== 'draft',
                'publish_at' => $title === 'future' ? now()->addDay() : now()->subDay(),
                'expires_at' => $title === 'expired' ? now()->subHour() : null,
            ]);
        }

        $response = $this->actingAs($this->member)->getJson(route('pwa.snapshot'))->assertOk()
            ->assertJsonPath('owner', $this->member->offlineKey())
            ->assertJsonPath('snapshot.steps.values.29', 4321)->assertJsonPath('snapshot.balance', 90)
            ->assertJsonPath('snapshot.points.0.amount', 90)->assertJsonPath('snapshot.news.0.title', 'current')
            ->assertJsonCount(1, 'snapshot.news')->assertJsonPath('snapshot.challenges.0.current', 123)
            ->assertJsonPath('snapshot.badges.0.name', 'Walk badge')
            ->assertDontSee(['private audit note', $this->member->email, $other->email, 'file_path', 'authentik_id']);
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->actingAs(User::factory()->create()->givePermissionTo('dashboard.view'))->getJson(route('pwa.snapshot'))
            ->assertOk()->assertJsonPath('snapshot.providers', null)->assertJsonPath('snapshot.balance', null);
    }

    public function test_reconnect_replays_only_the_same_members_matching_submission(): void
    {
        $payload = $this->submission();
        $this->actingAs($this->member)->postJson(route('pwa.evidence'), $payload)->assertCreated()
            ->assertJsonPath('owner', $this->member->offlineKey());
        $saved = StepEvidence::query()->sole();
        $this->assertSame('pending', $saved->status->value);
        $this->assertSame($this->member->id, $saved->user_id);
        Storage::disk('local')->assertExists($saved->file_path);
        $this->postJson(route('pwa.evidence'), $payload)->assertOk()->assertJsonPath('id', $saved->id);
        $this->postJson(route('pwa.evidence'), [...$payload, 'confirmedSteps' => 8123])->assertUnprocessable();
        $second = User::factory()->create()->assignRole('staff');
        $this->actingAs($second)->postJson(route('pwa.evidence'), $payload)->assertConflict();
        $this->postJson(route('pwa.evidence'), [...$payload, 'owner' => $second->offlineKey()])->assertUnprocessable();
        $this->assertDatabaseCount('step_evidences', 1);
        $this->assertDatabaseCount('point_transactions', 0);
        $this->assertDatabaseCount('audit_logs', 1);
    }

    public function test_expired_sessions_pending_users_and_accounts_without_permissions_cannot_sync(): void
    {
        $this->getJson(route('pwa.snapshot'))->assertUnauthorized();
        $this->postJson(route('pwa.evidence'))->assertUnauthorized();
        $this->actingAs(User::factory()->pendingApproval()->create()->assignRole('staff'))->getJson(route('pwa.snapshot'))->assertForbidden();
        $this->actingAs(User::factory()->create(['requires_health_profile' => true])->assignRole('staff'))->getJson(route('pwa.snapshot'))->assertForbidden();
        $this->actingAs(User::factory()->create()->givePermissionTo('dashboard.view'))->postJson(route('pwa.evidence'))->assertForbidden();
        $this->assertDatabaseCount('step_evidences', 0);
    }

    public function test_offline_evidence_cannot_bypass_validation(): void
    {
        $this->actingAs($this->member)->postJson(route('pwa.evidence'), [
            ...$this->submission(), 'photo' => UploadedFile::fake()->image('tiny.png', 50, 80),
            'confirmedSteps' => -3, 'provider' => 'unknown', 'evidenceDate' => now()->addDays(2)->toDateString(),
            'ocrConfidence' => 3,
        ])->assertUnprocessable()->assertJsonValidationErrors(['confirmedSteps', 'photo', 'provider', 'evidenceDate', 'ocrConfidence']);
        $this->assertDatabaseCount('step_evidences', 0);
    }
}
