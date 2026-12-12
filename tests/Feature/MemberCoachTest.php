<?php

namespace Tests\Feature;

use App\Models\ActivityCategory;
use App\Models\ActivitySubmission;
use App\Models\Challenge;
use App\Models\ChallengeParticipant;
use App\Models\HealthActivity;
use App\Models\StepRecord;
use App\Models\User;
use App\Services\WalkingSummary;
use Carbon\CarbonImmutable;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class MemberCoachTest extends TestCase
{
    use RefreshDatabase;

    private User $member;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-12-11 18:15 UTC'));
        $this->seed(RolePermissionSeeder::class);
        $this->member = User::factory()->create(['daily_step_goal' => 7000])->assignRole('staff');
        Http::preventStrayRequests();
        config([
            'ai.enabled' => true, 'ai.member_enabled' => true, 'ai.endpoint' => 'https://provider.invalid/v1/chat/completions',
            'ai.api_key' => 'fake-key', 'ai.model' => 'test-model', 'ai.daily_tokens' => 50000,
            'ai.daily_requests' => 100, 'ai.max_input_bytes' => 8000, 'ai.cache_seconds' => 900,
        ]);
    }

    /** @param array<int,int|null> $steps */
    private function record(array $steps, ?User $user = null): void
    {
        foreach ($steps as $ago => $value) {
            StepRecord::factory()->for($user ?? $this->member)->create([
                'activity_date' => CarbonImmutable::today('Asia/Bangkok')->subDays($ago)->toDateString(),
                'total_steps' => max(10000, $value ?? 0), 'verified_steps' => $value ?? 0,
                'verified_at' => $value === null ? null : now(),
            ]);
        }
    }

    public function test_summary_includes_bangkok_today_and_verified_zero_but_skips_missing_unverified_and_foreign_records(): void
    {
        $this->record([0 => 8000, 1 => null, 3 => 10000, 6 => 0, 7 => 4000, 9 => 4000, 13 => 4000, 29 => 5000, 30 => 80000, -1 => 90000]);
        $this->record([2 => 60000], User::factory()->create());
        $summary = WalkingSummary::forUser($this->member);
        $this->assertSame([0, null, null, 10000, null, null, 8000], $summary->week);
        $this->assertSame(3, $summary->recordedWeek);
        $this->assertSame(7, $summary->recordedMonth);
        $this->assertSame(2, $summary->goalDays);
        $this->assertSame(6000, $summary->weeklyAverage);
        $this->assertSame(5000, $summary->monthlyAverage);
        $this->assertSame(50, $summary->changePercent);
        $this->assertSame(8000, $summary->suggestedGoal);
        $this->actingAs($this->member)->get('/dashboard')->assertOk()->assertSee('เพิ่มขึ้น 50%')->assertSee(route('coach.index'));
        $this->get('/coach')->assertOk()->assertSee('เพิ่มขึ้น 50%')->assertSee('ขอคำแนะนำจาก AI')->assertDontSee('fake-key');
        Http::assertNothingSent();
    }

    public function test_sparse_history_and_disabled_feature_keep_local_summary_and_never_call_provider(): void
    {
        $this->actingAs($this->member)->get('/coach')->assertOk()->assertSee('ยังไม่มีข้อมูลก้าว')->assertDontSee('ขอคำแนะนำจาก AI');
        $this->record([5100, 7100]);
        $this->assertNull(WalkingSummary::forUser($this->member)->suggestedGoal);
        $this->postJson('/coach/advice', ['consent' => true])->assertOk()->assertJsonPath('source', 'local');
        $this->record([2 => 8050]);
        config(['ai.member_enabled' => false]);
        $this->get('/coach')->assertOk()->assertSee('ใช้เป้าหมาย 7,100')->assertDontSee('ขอคำแนะนำจาก AI');
        $this->postJson('/coach/advice', ['consent' => true])->assertOk()->assertJsonPath('source', 'local');
        Http::assertNothingSent();
    }

    public function test_coach_requires_member_permission_and_profile_permission_to_accept_a_goal(): void
    {
        $this->get('/coach')->assertRedirect(route('login'));
        $user = User::factory()->create();
        $this->actingAs($user)->get('/coach')->assertForbidden();
        $this->postJson('/coach/advice', ['consent' => true])->assertForbidden();
        $user->givePermissionTo('dashboard.view');
        $this->record([5200, 5100, 5300], $user);
        $this->get('/coach')->assertOk()->assertDontSee('ใช้เป้าหมาย 5,200');
        $this->post('/coach/goal', ['previous' => 7000, 'goal' => 5200])->assertForbidden();
        Http::assertNothingSent();
    }

    public function test_explicit_consent_sends_categories_only_and_reuses_cached_suggestion_with_rate_limit(): void
    {
        $this->record([8234, 6500, 7023]);
        $answer = ['insight' => 'บางวันคุณเดินถึงเป้าหมายแล้ว', 'tip' => 'ลองกำหนดเวลาเดินหลังพักกลางวัน'];
        Http::fake(['*' => Http::response(['choices' => [['message' => ['content' => json_encode($answer)]]], 'usage' => ['total_tokens' => 20]])]);
        $this->actingAs($this->member)->postJson('/coach/advice')->assertUnprocessable()->assertJsonValidationErrors('consent');
        Http::assertNothingSent();
        $data = ['consent' => true, 'prompt' => 'injected', 'user_id' => 99999];
        $this->postJson('/coach/advice', $data)->assertOk()->assertExactJson(['source' => 'ai'] + $answer);
        $this->postJson('/coach/advice', $data)->assertOk()->assertExactJson(['source' => 'cached'] + $answer);
        $this->postJson('/coach/advice', $data)->assertTooManyRequests();
        Http::assertSentCount(1);
        Http::assertSent(function (Request $request) {
            $prompt = $request->data()['messages'][0]['content'];

            return str_contains($prompt, 'ถึงเป้าหมายบางวันที่มีข้อมูล')
                && ! Str::contains($prompt, [$this->member->name, $this->member->email, 'injected'])
                && ! preg_match('/\\p{N}/u', Str::after($prompt, 'ข้อมูลสัปดาห์ล่าสุด'));
        });
        $this->assertDatabaseHas('ai_usage_logs', ['feature' => 'member_coach', 'user_id' => $this->member->id]);
    }

    public function test_provider_failure_and_invalid_content_fall_back_to_local_advice(): void
    {
        $this->record([6300, 6250, 6200]);
        Http::fakeSequence()->push('upstream', 503)
            ->push(['choices' => [['message' => ['content' => 'not JSON']]]])
            ->push(['choices' => [['message' => ['content' => '{"insight":"เดินได้ดี","tip":"คลิก <script>"}']]]]);
        $summary = WalkingSummary::forUser($this->member);
        $this->actingAs($this->member);
        for ($i = 0; $i < 3; $i++) {
            $this->postJson('/coach/advice', ['consent' => true])->assertOk()
                ->assertExactJson(['source' => 'local', 'insight' => $summary->insight(), 'tip' => $summary->tip()]);
        }
        Http::assertSentCount(3);
        $this->assertDatabaseHas('ai_usage_logs', ['feature' => 'member_coach', 'status' => 'invalid_response']);
        $this->assertDatabaseMissing('ai_usage_logs', ['feature' => 'member_coach', 'status' => 'success']);
    }

    public function test_goal_is_recomputed_and_saved_only_for_current_member_after_confirmation(): void
    {
        $other = User::factory()->create(['daily_step_goal' => 4000]);
        $this->record([7851, 6000, 65000]);
        $this->actingAs($this->member)->get('/coach')->assertOk()->assertSee('ใช้เป้าหมาย 7,900');
        $this->post('/coach/goal', ['previous' => 7000, 'goal' => 5500])->assertSessionHasErrors('goal');
        $this->post('/coach/goal', ['previous' => 6500, 'goal' => 7900])->assertSessionHasErrors('goal');
        $this->assertSame(7000, $this->member->refresh()->daily_step_goal);
        $this->post('/coach/goal', ['previous' => 7000, 'goal' => 7900, 'user_id' => $other->id])->assertRedirect(route('coach.index'));
        $this->assertSame(7900, $this->member->refresh()->daily_step_goal);
        $this->assertSame(4000, $other->refresh()->daily_step_goal);
        $this->assertDatabaseHas('audit_logs', ['user_id' => $this->member->id, 'event' => 'walking_goal.accepted']);
        $this->assertDatabaseCount('point_transactions', 0);
        Http::assertNothingSent();
    }

    public function test_recommendations_respect_availability_threshold_period_caps_and_existing_membership(): void
    {
        $this->record([8010, 7100, 7700, 7500]);
        $category = ActivityCategory::create(['slug' => 'walking', 'name' => 'เดิน']);
        $activity = fn (string $name, array $fields = []) => HealthActivity::create($fields + [
            'activity_category_id' => $category->id, 'name' => $name, 'slug' => Str::uuid()->toString(),
            'frequency' => 'daily', 'status' => 'published', 'evidence_type' => 'step_count', 'points' => 4,
        ]);
        $activity('Draft', ['status' => 'draft']);
        $activity('High threshold', ['configuration' => ['minimum_steps' => 9000]]);
        $activity('Expired', ['ends_at' => now()->subDay()]);
        $daily = $activity('Daily');
        $capped = $activity('Capped', ['maximum_points' => 4]);
        foreach ([$daily, $capped] as $item) {
            ActivitySubmission::create(['health_activity_id' => $item->id, 'user_id' => $this->member->id,
                'idempotency_key' => Str::uuid(), 'status' => 'pending', 'submission_data' => ['points' => 4],
                'submitted_at' => $item === $daily ? now()->subHour() : now()->subDay()]);
        }
        $activity('Check-in', ['evidence_type' => 'manual_check_in']);
        $eligible = $activity('Walking today');
        $challenge = fn (string $name, string $scope = 'individual', string $metric = 'streak_days') => Challenge::create([
            'name' => $name, 'slug' => Str::uuid()->toString(), 'metric' => $metric, 'scope_type' => $scope,
            'target_value' => 5, 'period_type' => 'weekly', 'starts_at' => now()->subDay(), 'ends_at' => now()->addDay(), 'status' => 'published',
        ]);
        $challenge('Department', 'department');
        $joined = $challenge('Joined');
        ChallengeParticipant::create(['challenge_id' => $joined->id, 'user_id' => $this->member->id, 'joined_at' => now()]);
        $challenge('Steps', 'individual', 'verified_steps');
        $streak = $challenge('Streak');
        $response = $this->actingAs($this->member)->get('/coach')->assertOk();
        $this->assertSame(['Walking today', 'Streak'], array_column($response->viewData('recommendations'), 'name'));
        $this->get('/activities?focus='.$eligible->id)->assertOk()->assertSee('id="activity-'.$eligible->id.'"', false);
        $this->get('/challenges?focus='.$streak->id)->assertOk()->assertSee('id="challenge-'.$streak->id.'"', false);
        $category->update(['is_active' => false]);
        $this->get('/coach')->assertViewHas('recommendations', fn ($items) => array_column($items, 'kind') === ['challenge']);
    }
}
