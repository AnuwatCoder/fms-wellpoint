<?php

namespace Tests\Feature\Steps;

use App\Models\AuditLog;
use App\Models\SystemSetting;
use App\Models\User;
use App\Models\WalkingSession;
use App\Services\WalkingFeature;
use App\UserRole;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class WalkingSessionTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $this->travelTo('2026-12-12 10:00:00');
    }

    public function test_staff_can_open_the_live_step_counter(): void
    {
        $user = User::factory()->create();
        $user->assignRole(UserRole::Staff->value);

        $response = $this->actingAs($user)->get(route('steps.walking'));

        $response
            ->assertOk()
            ->assertSee('เริ่มเดินด้วยมือถือของคุณ')
            ->assertSee('ข้อมูลเป็นค่าประมาณ')
            ->assertSee('ยังไม่ใช้รับ WellPoint อัตโนมัติ');
    }

    public function test_disabled_live_step_counter_redirects_staff_to_the_dashboard(): void
    {
        $user = User::factory()->create();
        $user->assignRole(UserRole::Staff->value);
        SystemSetting::factory()->create([
            'group' => 'steps',
            'key' => WalkingFeature::SETTING_KEY,
            'value' => false,
        ]);

        $response = $this->actingAs($user)->get(route('steps.walking'));

        $response
            ->assertRedirect(route('dashboard'))
            ->assertSessionHas('walking_unavailable', 'ผู้ดูแลระบบปิดการเริ่มเดินชั่วคราว กรุณาลองใหม่ภายหลัง');
    }

    public function test_disabled_live_step_counter_returns_403_when_syncing_a_session(): void
    {
        $user = User::factory()->create();
        $user->assignRole(UserRole::Staff->value);
        SystemSetting::factory()->create([
            'group' => 'steps',
            'key' => WalkingFeature::SETTING_KEY,
            'value' => false,
        ]);

        $response = $this->actingAs($user)->postJson(
            route('steps.walking-sessions.store'),
            $this->validPayload(),
        );

        $response
            ->assertForbidden()
            ->assertJsonPath('message', 'ผู้ดูแลระบบปิดการเริ่มเดินชั่วคราว กรุณาลองใหม่ภายหลัง');
        $this->assertDatabaseCount(WalkingSession::class, 0);
    }

    public function test_syncing_a_valid_session_stores_an_estimate_without_awarding_points(): void
    {
        $user = User::factory()->create();
        $user->assignRole(UserRole::Staff->value);
        $payload = $this->validPayload();
        $payload['user_id'] = User::factory()->create()->id;

        $response = $this->actingAs($user)->postJson(route('steps.walking-sessions.store'), $payload);

        $response
            ->assertCreated()
            ->assertJsonPath('data.client_session_id', $payload['client_session_id'])
            ->assertJsonPath('data.status', 'completed')
            ->assertJsonPath('data.already_synced', false)
            ->assertJsonPath('data.is_estimate', true)
            ->assertHeader('Cache-Control');
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));

        $walkingSession = WalkingSession::query()->sole();
        $this->assertSame($user->id, $walkingSession->user_id);
        $this->assertSame(1_200, $walkingSession->estimated_steps);
        $this->assertSame(900, $walkingSession->distance_meters);
        $this->assertSame('48.00', $walkingSession->estimated_calories);
        $this->assertTrue($walkingSession->is_estimate);
        $this->assertDatabaseHas(AuditLog::class, [
            'request_id' => $response->headers->get('X-Request-ID'),
            'auditable_type' => $walkingSession->getMorphClass(),
            'auditable_id' => $walkingSession->id,
            'event' => 'walking_session.synced',
        ]);
        $this->assertDatabaseCount('step_records', 0);
        $this->assertDatabaseCount('point_transactions', 0);
    }

    public function test_sync_is_idempotent_for_the_same_user_and_client_session(): void
    {
        $user = User::factory()->create();
        $user->assignRole(UserRole::Staff->value);
        $payload = $this->validPayload();

        $this->actingAs($user)->postJson(route('steps.walking-sessions.store'), $payload)->assertCreated();
        $response = $this->actingAs($user)->postJson(route('steps.walking-sessions.store'), $payload);

        $response
            ->assertOk()
            ->assertJsonPath('data.already_synced', true);
        $this->assertDatabaseCount(WalkingSession::class, 1);
        $this->assertDatabaseCount(AuditLog::class, 1);
    }

    public function test_user_cannot_sync_another_users_client_session_identifier(): void
    {
        $firstUser = User::factory()->create();
        $firstUser->assignRole(UserRole::Staff->value);
        $secondUser = User::factory()->create();
        $secondUser->assignRole(UserRole::Staff->value);
        $payload = $this->validPayload();

        $this->actingAs($firstUser)->postJson(route('steps.walking-sessions.store'), $payload)->assertCreated();
        $response = $this->actingAs($secondUser)->postJson(route('steps.walking-sessions.store'), $payload);

        $response
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['client_session_id']);
        $this->assertDatabaseCount(WalkingSession::class, 1);
        $this->assertSame($firstUser->id, WalkingSession::query()->sole()->user_id);
    }

    public function test_sync_rejects_impossible_step_rate_and_active_duration(): void
    {
        $user = User::factory()->create();
        $user->assignRole(UserRole::Staff->value);
        $payload = $this->validPayload();
        $payload['active_seconds'] = 700;
        $payload['estimated_steps'] = 4_000;

        $response = $this->actingAs($user)->postJson(route('steps.walking-sessions.store'), $payload);

        $response
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['active_seconds', 'estimated_steps']);
        $this->assertDatabaseCount(WalkingSession::class, 0);
    }

    public function test_sync_requires_authentication_and_step_permission(): void
    {
        $this->postJson(route('steps.walking-sessions.store'), $this->validPayload())->assertUnauthorized();

        $user = User::factory()->create();

        $this->actingAs($user)
            ->postJson(route('steps.walking-sessions.store'), $this->validPayload())
            ->assertForbidden();
        $this->assertDatabaseCount(WalkingSession::class, 0);
    }

    /** @return array<string, mixed> */
    private function validPayload(): array
    {
        return [
            'client_session_id' => (string) Str::uuid(),
            'started_at' => '2026-12-12T09:50:00+00:00',
            'ended_at' => '2026-12-12T10:00:00+00:00',
            'active_seconds' => 500,
            'estimated_steps' => 1_200,
            'sensor_summary' => [
                'algorithm_version' => '1.0.0',
                'sample_count' => 10_000,
                'detected_peaks' => 1_200,
                'permission_state' => 'granted',
                'automatically_paused_count' => 1,
            ],
        ];
    }
}
