<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Ai\AiResult;
use App\Services\Ai\AiService;
use App\Services\Ai\AiUsage;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AiFoundationTest extends TestCase
{
    use RefreshDatabase;

    private AiService $ai;

    private const ANSWER = ['choices' => [['message' => ['content' => 'private response']]], 'usage' => ['total_tokens' => 20]];

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        config([
            'ai.enabled' => true, 'ai.endpoint' => 'https://provider.invalid/v1/chat/completions',
            'ai.api_key' => 'test-secret', 'ai.model' => 'example-model', 'ai.timeout' => 8,
            'ai.max_output_tokens' => 256, 'ai.max_input_bytes' => 8000, 'ai.cache_seconds' => 60,
            'ai.daily_requests' => 10, 'ai.daily_tokens' => 5000,
        ]);
        $this->ai = app(AiService::class);
    }

    public function test_ordinary_check_is_offline_and_live_checks_never_return_provider_content_or_reuse_cache(): void
    {
        Http::fake(['*' => Http::response(self::ANSWER)]);
        $this->artisan('wellpoint:ai-check')->expectsOutputToContain('"configuration":"ready"')->assertSuccessful();
        Http::assertNothingSent();
        $this->artisan('wellpoint:ai-check --live')->expectsOutputToContain('"reported_tokens":20')->assertSuccessful();
        $this->assertNull($this->ai->probe()->text);
        Http::assertSentCount(2);
        Http::assertSent(fn (Request $request) => $request->url() === config('ai.endpoint')
            && $request->hasHeader('Authorization', 'Bearer test-secret')
            && $request->data() === [
                'model' => 'example-model', 'messages' => [['role' => 'user', 'content' => 'Reply only with OK.']],
                'max_tokens' => 32, 'stream' => false,
            ]);
        $this->assertDatabaseHas('ai_usage_days', ['tokens' => 40, 'requests' => 2]);
    }

    public function test_disabled_incomplete_and_invalid_inputs_never_send_requests(): void
    {
        Http::fake();
        config(['ai.enabled' => false]);
        $this->assertSame('disabled', $this->ai->probe()->status);
        config(['ai.enabled' => true, 'ai.api_key' => '']);
        $this->assertSame('unconfigured', $this->ai->probe()->status);
        config(['ai.api_key' => 'test-secret', 'ai.endpoint' => 'http://provider.invalid']);
        $this->artisan('wellpoint:ai-check --live')->assertFailed();
        config(['ai.endpoint' => 'https://provider.invalid', 'ai.max_input_bytes' => 2]);
        $user = User::factory()->create();
        $this->assertSame('invalid_input', $this->ai->complete('test', 'ไทย', $user)->status);
        $this->assertSame('invalid_input', $this->ai->complete('invalid feature', 'OK', $user)->status);
        Http::assertNothingSent();
        $this->assertDatabaseCount('ai_usage_logs', 0);
    }

    public function test_cache_is_encrypted_scoped_and_expires_without_recharging_hits(): void
    {
        Http::fake(['*' => Http::response(self::ANSWER)]);
        $actor = User::factory()->create();
        $other = User::factory()->create();
        $call = fn () => $this->ai->complete('sample', 'private input', $actor);
        $this->assertSame('success', $call()->status);
        $this->assertSame('cached', $call()->status);
        $this->assertSame('private response', $call()->text);
        Http::assertSentCount(1);
        $this->assertSame(1, app(AiUsage::class)->summary()['requests']);
        $this->assertSame(2, app(AiUsage::class)->summary()['cached']);
        $this->assertSame('success', $this->ai->complete('sample', 'private input', $other)->status);
        $this->assertSame('success', $this->ai->complete('another', 'private input', $actor)->status);
        $this->assertSame('success', $this->ai->complete('sample', 'new input', $actor)->status);
        $this->travel(61)->seconds();
        $this->assertSame('success', $call()->status);
        config(['ai.model' => 'other-model']);
        $this->assertSame('success', $call()->status);
        Http::assertSentCount(6);
        $stored = DB::table('ai_usage_logs')->get()->toJson().serialize(Cache::store('array')->getStore()->all());
        foreach (['test-secret', 'private input', 'private response', 'provider.invalid'] as $secret) {
            $this->assertStringNotContainsString($secret, $stored);
        }
    }

    public function test_failures_do_not_leak_or_cache_error_responses_and_keep_unknown_usage_reserved(): void
    {
        Http::fakeSequence()
            ->push('confidential provider error', 401)
            ->push([], 429)
            ->push('not valid JSON')
            ->push(['choices' => [['finish_reason' => 'length', 'message' => ['content' => 'partial']]]])
            ->pushFailedConnection()
            ->push(['choices' => [['message' => ['content' => 'done']]]]);
        $user = User::factory()->create();
        foreach (['http_error', 'http_error', 'invalid_response', 'invalid_response', 'connection_error', 'success'] as $expected) {
            $result = $this->ai->complete('sample', 'hello', $user);
            $this->assertSame($expected, $result->status);
            $this->assertStringNotContainsString('confidential', $result->message());
        }
        $this->assertDatabaseHas('ai_usage_days', ['requests' => 6, 'tokens' => 6 * (5 + 64 + 256)]);
        $this->assertSame(5, app(AiUsage::class)->summary()['failed']);
        $this->assertStringNotContainsString('confidential', DB::table('ai_usage_logs')->get()->toJson());
    }

    public function test_token_and_request_limits_apply_before_http_and_reset_at_local_midnight(): void
    {
        Http::fake(['*' => Http::response(self::ANSWER)]);
        $this->travelTo('2026-12-12 16:59:59 UTC');
        config(['ai.daily_tokens' => 10]);
        $this->assertSame('limit_reached', $this->ai->probe()->status);
        Http::assertNothingSent();
        config(['ai.daily_tokens' => 1000, 'ai.daily_requests' => 1]);
        $this->assertTrue($this->ai->probe()->successful());
        $this->assertSame('limit_reached', $this->ai->probe()->status);
        $this->travel(2)->seconds();
        $this->assertTrue($this->ai->probe()->successful());
        $this->assertDatabaseHas('ai_usage_days', ['day' => '2026-12-12', 'requests' => 1, 'tokens' => 20]);
        $this->assertDatabaseHas('ai_usage_days', ['day' => '2026-12-13', 'requests' => 1, 'tokens' => 20]);
        Http::assertSentCount(2);
    }

    public function test_in_flight_requests_reserve_tokens_until_reconciliation_and_cache_hits_still_work(): void
    {
        Http::fake(['*' => Http::response(self::ANSWER)]);
        $actor = User::factory()->create();
        $usage = app(AiUsage::class);
        config(['ai.daily_tokens' => 400]);
        $this->assertTrue($this->ai->complete('sample', 'hello', $actor)->successful());
        $id = $usage->reserve($usage->today(), 'sample', $actor->id, 350);
        $this->assertNotNull($id);
        $this->assertSame('limit_reached', $this->ai->probe()->status);
        $this->assertSame('cached', $this->ai->complete('sample', 'hello', $actor)->status);
        Http::assertSentCount(1);
        $usage->finish($id, new AiResult('success', tokens: 15), 50);
        $this->assertSame(35, $usage->summary()['tokens']);
        $this->assertTrue($this->ai->probe()->successful());
    }

    public function test_usage_history_pages_through_older_entries_in_groups_of_fifteen(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $super = User::factory()->create()->assignRole('super-admin');
        $usage = app(AiUsage::class);
        foreach (range(1, 16) as $number) {
            $usage->cached(sprintf('sample_%02d', $number), $super->id);
        }

        $this->actingAs($super)->get(route('admin.ai.index'))->assertOk()
            ->assertSeeInOrder(['sample_16', 'sample_02'])->assertDontSee('sample_01')
            ->assertSee('page=2#usage-history');
        $this->get(route('admin.ai.index', ['page' => 2]))->assertOk()
            ->assertSee('sample_01')->assertDontSee('sample_02');
    }

    public function test_only_verified_super_admin_can_view_usage_or_trigger_the_fixed_throttled_probe(): void
    {
        $this->seed(RolePermissionSeeder::class);
        Http::fake(['*' => Http::response(self::ANSWER)]);
        $page = route('admin.ai.index');
        $test = route('admin.ai.test');
        $this->get($page)->assertRedirect(route('login'));
        foreach (['staff', 'admin'] as $role) {
            $this->actingAs(User::factory()->create()->assignRole($role))->get($page)->assertForbidden();
            $this->post($test)->assertForbidden();
        }
        $this->actingAs(User::factory()->unverified()->create()->assignRole('super-admin'))->post($test)->assertRedirect(route('verification.notice'));
        $super = User::factory()->create()->assignRole('super-admin');
        $this->actingAs($super)->get($page)->assertOk()->assertSee('การใช้งาน AI')->assertDontSee('test-secret');
        Http::assertNothingSent();
        for ($i = 0; $i < 3; $i++) {
            $this->post($test, ['prompt' => 'arbitrary', 'endpoint' => 'https://other.invalid'])->assertRedirect($page);
        }
        $this->post($test)->assertTooManyRequests();
        Http::assertSentCount(3);
        Http::assertNotSent(fn (Request $request) => $request->url() !== config('ai.endpoint') || str_contains($request->body(), 'arbitrary'));
        $this->get($page)->assertOk()->assertSee('20 โทเคน')->assertDontSee('test-secret')->assertDontSee('private response')->assertDontSee('provider.invalid');
        $this->assertDatabaseHas('ai_usage_logs', ['user_id' => $super->id, 'status' => 'success', 'reported_tokens' => 20]);
    }
}
