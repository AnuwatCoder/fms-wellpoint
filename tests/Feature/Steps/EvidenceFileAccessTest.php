<?php

namespace Tests\Feature\Steps;

use App\Models\StepEvidence;
use App\Models\User;
use App\UserRole;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class EvidenceFileAccessTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        Storage::fake('local');
    }

    public function test_owner_can_view_private_evidence_with_no_store_headers(): void
    {
        $owner = User::factory()->create();
        $evidence = StepEvidence::factory()->create(['user_id' => $owner->id]);
        Storage::disk('local')->put($evidence->file_path, 'private-image');

        $response = $this->actingAs($owner)->get(URL::temporarySignedRoute('steps.evidence.file', now()->addMinutes(10), ['evidence' => $evidence->id]));

        $this->get(route('steps.evidence.file', $evidence))->assertForbidden();
        $this->get(URL::temporarySignedRoute('steps.evidence.file', now()->subMinute(), ['evidence' => $evidence->id]))->assertForbidden();
        $response->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString('private', (string) $response->headers->get('Cache-Control'));
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
    }

    public function test_other_member_receives_not_found_but_reviewer_can_view(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $reviewer = User::factory()->create();
        $reviewer->assignRole(UserRole::Admin->value);
        $evidence = StepEvidence::factory()->create(['user_id' => $owner->id]);
        Storage::disk('local')->put($evidence->file_path, 'private-image');

        $this->actingAs($other)->get(URL::temporarySignedRoute('steps.evidence.file', now()->addMinutes(10), ['evidence' => $evidence->id]))->assertNotFound();
        $this->actingAs($reviewer)->get(URL::temporarySignedRoute('steps.evidence.file', now()->addMinutes(10), ['evidence' => $evidence->id]))->assertOk();
    }
}
