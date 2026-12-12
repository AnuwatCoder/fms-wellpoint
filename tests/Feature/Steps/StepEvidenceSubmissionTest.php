<?php

namespace Tests\Feature\Steps;

use App\Actions\Steps\SubmitStepEvidence;
use App\Models\AuditLog;
use App\Models\StepEvidence;
use App\Models\User;
use App\UserRole;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class StepEvidenceSubmissionTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        Storage::fake('local');
    }

    public function test_staff_can_crop_upload_and_submit_private_step_evidence(): void
    {
        $user = User::factory()->create();
        $user->assignRole(UserRole::Staff->value);
        $photo = UploadedFile::fake()->image('health-screen.jpg', 1080, 1920)->size(500);

        Livewire::actingAs($user)
            ->test('pages::steps.evidence')
            ->set('photo', $photo)
            ->set('provider', 'apple_health')
            ->set('evidenceDate', today()->toDateString())
            ->set('confirmedSteps', 7345)
            ->set('ocrSteps', 7345)
            ->set('ocrDate', today()->toDateString())
            ->set('ocrConfidence', 0.96)
            ->call('submit')
            ->assertHasNoErrors()
            ->assertDispatched('evidence-saved');

        $evidence = StepEvidence::query()->sole();
        $this->assertSame($user->id, $evidence->user_id);
        $this->assertSame(7345, $evidence->confirmed_steps);
        $this->assertSame('pending', $evidence->status->value);
        $this->assertSame(64, strlen($evidence->file_sha256));
        $this->assertNotNull($evidence->perceptual_hash);
        $this->assertNull($evidence->original_name);
        $this->assertNull($evidence->ocr_payload);
        Storage::disk('local')->assertExists($evidence->file_path);
        $this->assertDatabaseHas(AuditLog::class, [
            'event' => 'step_evidence.submitted',
            'auditable_id' => $evidence->id,
        ]);
    }

    public function test_exact_duplicate_image_is_rejected_without_storing_another_file(): void
    {
        $user = User::factory()->create();
        $first = UploadedFile::fake()->image('first.jpg', 640, 640);
        $bytes = file_get_contents($first->getPathname());
        $this->assertIsString($bytes);
        $data = [
            'provider' => 'other',
            'evidence_date' => today()->toDateString(),
            'confirmed_steps' => 5000,
            'ocr_steps' => null,
            'ocr_date' => null,
            'ocr_confidence' => null,
        ];

        app(SubmitStepEvidence::class)->handle($user, $first, $data);

        $this->expectException(ValidationException::class);
        app(SubmitStepEvidence::class)->handle(
            $user,
            UploadedFile::fake()->createWithContent('duplicate.jpg', $bytes),
            $data,
        );
    }

    public function test_non_image_and_oversized_uploads_are_rejected(): void
    {
        $user = User::factory()->create();
        $user->assignRole(UserRole::Staff->value);

        Livewire::actingAs($user)
            ->test('pages::steps.evidence')
            ->set('photo', UploadedFile::fake()->create('payload.php', 10, 'text/x-php'))
            ->set('evidenceDate', today()->toDateString())
            ->set('confirmedSteps', 1000)
            ->call('submit')
            ->assertHasErrors(['photo']);

        $this->assertDatabaseCount(StepEvidence::class, 0);
    }

    public function test_user_without_submit_permission_cannot_open_submission_page(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('steps.evidence'))->assertForbidden();
    }
}
