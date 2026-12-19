<?php

namespace Tests\Feature;

use App\Enums\StepEvidenceStatus;
use App\Models\ActivityCategory;
use App\Models\ActivitySubmission;
use App\Models\HealthActivity;
use App\Models\StepEvidence;
use App\Models\User;
use App\Services\Ai\AdminAssistant;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class AdminAssistantTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $staff;

    private StepEvidence $evidence;

    private const ACTIVITY = ['theme' => 'water', 'evidence_type' => 'photo', 'frequency' => 'daily', 'use_ai' => true];

    private const CHALLENGE = ['scope_type' => 'team', 'metric' => 'verified_steps', 'use_ai' => true];

    private const REVIEW = ['title' => 'ตรวจวันที่กับภาพต้นฉบับ', 'body' => 'กรุณาตรวจสอบวันที่ที่ระบุให้ตรงกับภาพ'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $this->admin = User::factory()->create()->assignRole('admin');
        $this->staff = User::factory()->create()->assignRole('staff');
        $this->evidence = StepEvidence::factory()->for($this->staff)->create([
            'ocr_date' => today()->subDay(), 'ocr_steps' => 5823, 'confirmed_steps' => 13579,
            'ocr_confidence' => 0.45, 'risk_level' => 'high', 'ocr_payload' => ['text' => 'secret-payload'],
        ]);
        Http::preventStrayRequests();
        config(['ai.enabled' => true, 'ai.admin_enabled' => true, 'ai.model' => 'test', 'ai.endpoint' => 'https://provider.invalid/chat/completions',
            'ai.api_key' => 'test-secret', 'ai.daily_tokens' => 50000, 'ai.daily_requests' => 100, 'ai.cache_seconds' => 900]);
    }

    private function submission(): ActivitySubmission
    {
        $category = ActivityCategory::create(['name' => 'Test', 'slug' => 'test']);
        $activity = HealthActivity::create(['activity_category_id' => $category->id, 'name' => 'secret-activity', 'slug' => 'test', 'evidence_type' => 'photo']);

        return ActivitySubmission::create(['health_activity_id' => $activity->id, 'user_id' => $this->staff->id, 'idempotency_key' => Str::uuid(),
            'status' => 'pending', 'risk_level' => 'high', 'evidence_path' => 'secret-path', 'submitted_at' => now(),
            'submission_data' => ['mode' => 'photo', 'points' => 217, 'text' => 'secret-data']]);
    }

    private function completion(array $draft): array
    {
        return ['choices' => [['message' => ['content' => json_encode($draft)]]], 'usage' => ['total_tokens' => 24]];
    }

    public function test_admin_views_show_checks_for_authorized_tasks_without_automatic_requests(): void
    {
        $this->submission();
        $this->actingAs($this->admin)->get('/admin/evidences')->assertOk()
            ->assertSee('วันที่จาก OCR ต่าง')->assertSee('ยอดก้าวจาก OCR ต่าง')->assertSee('ความมั่นใจของ OCR ต่ำ')->assertSee('ให้ AI ช่วยร่าง');
        $this->get('/admin/project/activities?tab=reviews')->assertOk()->assertSee('ตรวจที่มาของภาพซ้ำ');
        $this->get('/admin/project/activities?create=1')->assertOk()->assertSee('ช่วยร่างชื่อและรายละเอียดกิจกรรม');
        $this->get('/admin/project/challenges?create=1')->assertOk()->assertSee('ช่วยร่างชื่อและรายละเอียดภารกิจ');
        $this->get('/admin/project/rewards')->assertOk()->assertDontSee('ให้ AI ช่วยร่าง');
        $this->get('/admin/ai')->assertForbidden();
        $this->evidence->update(['ocr_steps' => null, 'ocr_date' => null]);
        $this->assertStringContainsString('ไม่มียอดก้าวจาก OCR', implode(' ', AdminAssistant::checks($this->evidence)));
        Http::assertNothingSent();
    }

    public function test_routes_require_authentication_and_task_specific_permission(): void
    {
        $steps = route('admin.assistant.steps', $this->evidence);
        $this->postJson($steps, ['use_ai' => true])->assertUnauthorized();
        $this->actingAs($this->staff);
        foreach ([$steps, route('admin.assistant.submission', $this->submission()), route('admin.assistant.activities'), route('admin.assistant.challenges')] as $url) {
            $this->postJson($url, ['use_ai' => true])->assertForbidden();
        }
        $manager = User::factory()->create()->givePermissionTo('activities.manage');
        $this->actingAs($manager)->postJson($steps, ['use_ai' => true])->assertForbidden();
        $this->postJson(route('admin.assistant.challenges'), self::CHALLENGE)->assertForbidden();
        $this->postJson(route('admin.assistant.activities'), ['use_ai' => false] + self::ACTIVITY)->assertOk();
        Http::assertNothingSent();
    }

    public function test_own_and_processed_records_are_blocked_before_any_ai_call(): void
    {
        $submission = $this->submission();
        $this->actingAs($this->admin);
        foreach (['steps' => $this->evidence, 'submission' => $submission] as $kind => $item) {
            $url = route('admin.assistant.'.$kind, $item);
            $item->update(['user_id' => $this->admin->id]);
            $this->postJson($url, ['use_ai' => true])->assertForbidden();
            $item->update(['user_id' => $this->staff->id, 'status' => 'approved']);
            $this->postJson($url, ['use_ai' => true])->assertConflict();
        }
        Http::assertNothingSent();
    }

    public function test_review_uses_categorical_signals_and_never_changes_evidence_or_points(): void
    {
        Http::fake(['*' => Http::response($this->completion(self::REVIEW))]);
        $url = route('admin.assistant.steps', $this->evidence);
        $this->actingAs($this->admin)->postJson($url, ['note' => 'injected'])->assertUnprocessable();
        $this->postJson($url, ['use_ai' => true, 'prompt' => 'injected', 'decision' => 'approved'])
            ->assertOk()->assertExactJson(['source' => 'ai'] + self::REVIEW);
        $this->postJson($url, ['use_ai' => true])->assertJsonPath('source', 'cached');
        Http::assertSentCount(1);
        Http::assertSent(function (Request $request) {
            $prompt = $request->data()['messages'][0]['content'];

            return str_contains($prompt, 'วันที่จาก OCR ต่าง') && str_contains($prompt, 'ความมั่นใจของ OCR ต่ำ')
                && ! Str::contains($prompt, [$this->staff->name, $this->staff->email, $this->admin->email, $this->evidence->file_path,
                    $this->evidence->file_sha256, 'injected', 'secret-payload', '13579', '5823', $this->evidence->evidence_date->toDateString()]);
        });
        $this->assertSame(StepEvidenceStatus::Pending, $this->evidence->refresh()->status);
        $this->assertNull($this->evidence->review_note);
        $this->assertDatabaseCount('step_records', 0);
        $this->assertDatabaseCount('point_transactions', 0);
        $this->assertDatabaseHas('ai_usage_logs', ['feature' => 'admin_step_review', 'user_id' => $this->admin->id, 'status' => 'success']);
        $this->actingAs(User::factory()->create()->assignRole('super-admin'))->get('/admin/ai')->assertOk()->assertSee('ช่วยตรวจหลักฐานก้าว');
    }

    public function test_submission_context_is_built_from_mode_and_risk_without_sending_raw_data(): void
    {
        $submission = $this->submission();
        Http::fake(['*' => Http::response($this->completion(['title' => 'เทียบภาพกับกิจกรรม', 'body' => 'กรุณาตรวจสอบภาพที่ส่งอีกครั้ง']))]);
        $this->actingAs($this->admin)->postJson(route('admin.assistant.submission', $submission), ['use_ai' => true])
            ->assertOk()->assertJsonPath('source', 'ai');
        Http::assertSent(function (Request $request) {
            $prompt = $request->data()['messages'][0]['content'];

            return str_contains($prompt, 'ตรวจที่มาของภาพซ้ำ') && ! Str::contains($prompt, ['secret-', '217', $this->staff->name]);
        });
        $this->assertSame('pending', $submission->refresh()->status);
        $this->assertNull($submission->review_note);
        $this->assertDatabaseCount('point_transactions', 0);
    }

    public function test_draft_choices_are_validated_and_free_text_cannot_reach_provider_or_publish(): void
    {
        Http::fakeSequence()->push($this->completion(['title' => 'เดินไปด้วยกัน', 'body' => 'ร่วมบันทึกการเดินประจำวัน']))
            ->push($this->completion(['title' => 'รวมพลังทีม', 'body' => 'มาสะสมก้าวที่ยืนยันแล้วด้วยกัน']));
        $this->actingAs($this->admin);
        $activity = route('admin.assistant.activities');
        $challenge = route('admin.assistant.challenges');
        $this->postJson($activity, ['theme' => 'injected'] + self::ACTIVITY)->assertUnprocessable();
        $this->postJson($challenge, ['metric' => 'injected'] + self::CHALLENGE)->assertUnprocessable();
        $this->postJson($activity, ['evidence_type' => 'step_count', 'name' => 'injected', 'status' => 'published'] + self::ACTIVITY)
            ->assertOk()->assertJsonPath('title', 'เดินไปด้วยกัน');
        $this->postJson($challenge, ['description' => 'injected', 'bonus_points' => 5000] + self::CHALLENGE)
            ->assertOk()->assertJsonPath('title', 'รวมพลังทีม');
        Http::assertSentCount(2);
        Http::assertSent(fn (Request $request) => str_contains($request->data()['messages'][0]['content'], 'เดินในชีวิตประจำวัน'));
        Http::assertSent(fn (Request $request) => str_contains($request->data()['messages'][0]['content'], 'ภารกิจระดับทีม'));
        Http::assertNotSent(fn (Request $request) => Str::contains($request->body(), ['injected', '5000']));
        $this->assertDatabaseCount('health_activities', 0);
        $this->assertDatabaseCount('challenges', 0);
    }

    public function test_unavailable_and_unsafe_responses_fall_back_without_caching_or_leaking_content(): void
    {
        Http::fakeSequence()->push('provider error', 503)
            ->push($this->completion(['title' => 'อนุมัติทันที', 'body' => 'ผ่านการตรวจแล้ว']))
            ->push($this->completion(['title' => 'ตรวจภาพ', 'body' => 'ดูที่ <script>']))
            ->push($this->completion(self::REVIEW + ['decision' => 'approved']))
            ->push($this->completion(self::REVIEW));
        $this->actingAs($this->admin);
        $url = route('admin.assistant.steps', $this->evidence);
        for ($i = 0; $i < 4; $i++) {
            $this->postJson($url, ['use_ai' => true])->assertOk()->assertJsonPath('source', 'local')
                ->assertJsonPath('title', AdminAssistant::checks($this->evidence)[0]);
        }
        $this->postJson($url, ['use_ai' => true])->assertJsonPath('source', 'ai');
        $this->assertDatabaseHas('ai_usage_logs', ['status' => 'invalid_response', 'feature' => 'admin_step_review']);
        Http::assertSentCount(5);
    }

    public function test_local_mode_admin_switch_and_shared_rate_limit(): void
    {
        $this->actingAs($this->admin);
        $this->postJson(route('admin.assistant.activities'), ['use_ai' => false] + self::ACTIVITY)
            ->assertOk()->assertJsonPath('source', 'local')->assertJsonPath('title', 'ชวนกันดื่มน้ำระหว่างวัน');
        config(['ai.admin_enabled' => false]);
        $this->get('/admin/evidences')->assertOk()->assertDontSee('ให้ AI ช่วยร่าง')->assertSee('ดูแบบร่างในระบบ');
        for ($i = 0; $i < 9; $i++) {
            $this->postJson(route('admin.assistant.challenges'), self::CHALLENGE)->assertOk()->assertJsonPath('source', 'local');
        }
        $this->postJson(route('admin.assistant.steps', $this->evidence), ['use_ai' => true])->assertTooManyRequests();
        Http::assertNothingSent();
        $this->assertDatabaseCount('ai_usage_logs', 0);
    }
}
