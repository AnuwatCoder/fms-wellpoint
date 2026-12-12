<?php

namespace Tests\Feature\Steps;

use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class SmartOcrTest extends TestCase
{
    use RefreshDatabase;

    private User $member;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $this->member = User::factory()->create()->assignRole('staff');
        Http::preventStrayRequests();
        config([
            'ai.enabled' => true, 'ai.ocr_enabled' => true, 'ai.endpoint' => 'https://provider.invalid/chat/completions',
            'ai.api_key' => 'fake-private-key', 'ai.model' => 'base-model', 'ai.ocr_model' => 'vision-model',
            'ai.daily_requests' => 100, 'ai.daily_tokens' => 50000, 'ai.cache_seconds' => 900,
        ]);
    }

    private function crop(): UploadedFile
    {
        $file = UploadedFile::fake()->image('private-name.jpg', 480, 640);

        return UploadedFile::fake()->createWithContent('private-name.jpg', file_get_contents($file->getPathname()).'embedded-private-data');
    }

    private function answer(string $text): array
    {
        return ['choices' => [['message' => ['content' => $text]]], 'usage' => ['total_tokens' => 451]];
    }

    public function test_requires_authenticated_verified_member_with_permission_and_consent(): void
    {
        $url = route('steps.smart-ocr');
        $this->postJson($url)->assertUnauthorized();
        $this->actingAs(User::factory()->create())->postJson($url)->assertForbidden();
        $this->actingAs(User::factory()->unverified()->create()->assignRole('staff'))->postJson($url)->assertForbidden();
        $this->actingAs($this->member)->get(route('steps.evidence'))->assertOk()->assertSee('AI Smart OCR')->assertDontSee('fake-private-key');
        $this->postJson($url, ['crop' => $this->crop()])->assertUnprocessable()->assertJsonValidationErrors('consent');
        Http::assertNothingSent();
    }

    public function test_rejects_wrong_type_dimensions_and_oversize_before_calling_ai(): void
    {
        $this->actingAs($this->member);
        foreach ([UploadedFile::fake()->image('test.png', 500, 500), UploadedFile::fake()->image('wide.jpg', 1601, 400),
            UploadedFile::fake()->image('big.jpg', 640, 640)->size(2049)] as $file) {
            $this->postJson(route('steps.smart-ocr'), ['consent' => true, 'crop' => $file])->assertUnprocessable()->assertJsonValidationErrors('crop');
        }
        Http::assertNothingSent();
    }

    public function test_only_reencoded_pixels_and_fixed_prompt_are_sent_and_no_result_is_cached_or_submitted(): void
    {
        Http::fake(['*' => Http::response($this->answer('{"date":"2568-08-12","steps":8234}'))]);
        $this->actingAs($this->member);
        for ($i = 0; $i < 2; $i++) {
            $response = $this->postJson(route('steps.smart-ocr'), [
                'consent' => '1', 'crop' => $this->crop(), 'prompt' => 'injected', 'provider' => 'secret-provider', 'user_id' => 99999,
            ])->assertOk()->assertExactJson(['reading' => ['steps' => 8234, 'date' => '2025-08-12']]);
            $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        }
        Http::assertSentCount(2);
        Http::assertSent(function (Request $request) {
            $data = $request->data();
            $content = $data['messages'][0]['content'];
            $url = $content[1]['image_url']['url'];
            $bytes = base64_decode(Str::after($url, ','), true);

            return $data['model'] === 'vision-model' && $content[0]['type'] === 'text' && $content[1]['type'] === 'image_url'
                && str_starts_with($url, 'data:image/jpeg;base64,') && getimagesizefromstring($bytes)[0] === 480
                && ! str_contains($bytes, 'embedded-private-data')
                && ! Str::contains($content[0]['text'], [$this->member->email, $this->member->name, 'injected', 'secret-provider', 'private-name.jpg']);
        });
        $this->assertDatabaseHas('ai_usage_days', ['requests' => 2, 'tokens' => 902]);
        $this->assertDatabaseHas('ai_usage_logs', ['feature' => 'smart_ocr', 'user_id' => $this->member->id, 'status' => 'success']);
        $this->assertDatabaseCount('step_evidences', 0);
        $this->assertDatabaseCount('point_transactions', 0);
    }

    public function test_zero_and_partial_readings_are_valid_without_filling_missing_fields_and_rate_is_limited(): void
    {
        config(['ai.ocr_model' => null]);
        $sequence = Http::fakeSequence();
        foreach ([['steps' => 0, 'date' => null], ['date' => '2024-02-29', 'steps' => null], ['date' => null, 'steps' => null]] as $values) {
            $sequence->push($this->answer(json_encode($values)));
            $this->actingAs($this->member)->postJson(route('steps.smart-ocr'), ['consent' => true, 'crop' => $this->crop()])
                ->assertOk()->assertExactJson(['reading' => $values]);
        }
        $this->postJson(route('steps.smart-ocr'), ['consent' => true, 'crop' => $this->crop()])->assertTooManyRequests();
        Http::assertSentCount(3);
        Http::assertSent(fn (Request $request) => $request->data()['model'] === 'base-model');
    }

    public static function invalidReadings(): array
    {
        return [
            ['{"steps":200001,"date":null}'], ['{"steps":-1,"date":null}'], ['{"steps":"1234","date":null}'],
            ['{"steps":5000,"date":"2025-02-29"}'], ['{"steps":5000,"date":"2099-12-12"}'],
            ['{"steps":5000,"date":null,"note":"extra"}'], ['provider text'],
        ];
    }

    #[DataProvider('invalidReadings')]
    public function test_unsafe_or_impossible_readings_are_not_exposed(string $text): void
    {
        Http::fake(['*' => Http::response($this->answer($text))]);
        $this->actingAs($this->member)->postJson(route('steps.smart-ocr'), ['consent' => true, 'crop' => $this->crop()])
            ->assertOk()->assertExactJson(['reading' => null]);
        $this->assertDatabaseHas('ai_usage_logs', ['feature' => 'smart_ocr', 'status' => 'invalid_response']);
    }

    public function test_disabled_and_insufficient_quota_keep_local_ocr_and_provider_errors_are_private(): void
    {
        Http::fake(['*' => Http::response('private provider details', 503)]);
        config(['ai.ocr_enabled' => false]);
        $this->actingAs($this->member)->get(route('steps.evidence'))->assertOk()->assertDontSee('AI Smart OCR')->assertSee('ใช้ภาพเต็ม');
        $this->postJson(route('steps.smart-ocr'), ['consent' => true, 'crop' => $this->crop()])->assertExactJson(['reading' => null]);
        config(['ai.ocr_enabled' => true, 'ai.daily_tokens' => 2048]);
        $this->postJson(route('steps.smart-ocr'), ['consent' => true, 'crop' => $this->crop()])->assertExactJson(['reading' => null]);
        Http::assertNothingSent();
        config(['ai.daily_tokens' => 50000]);
        $this->postJson(route('steps.smart-ocr'), ['consent' => true, 'crop' => $this->crop()])->assertExactJson(['reading' => null]);
        Http::assertSentCount(1);
        $this->assertDatabaseHas('ai_usage_logs', ['feature' => 'smart_ocr', 'status' => 'http_error']);
    }

    public function test_diagnostic_only_sends_a_synthetic_image_when_live_and_checks_the_actual_values(): void
    {
        Http::fakeSequence()->push($this->answer('{"steps":10000,"date":"2025-08-12"}'))->push($this->answer('{"steps":8234,"date":"2025-08-12"}'));
        $this->artisan('wellpoint:ai-check --ocr')->assertSuccessful();
        Http::assertNothingSent();
        $this->artisan('wellpoint:ai-check --ocr --live')->assertFailed();
        $this->artisan('wellpoint:ai-check --ocr --live')->assertSuccessful();
        $this->assertDatabaseHas('ai_usage_logs', ['feature' => 'smart_ocr_test', 'status' => 'success', 'user_id' => null]);
    }
}
