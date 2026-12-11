<?php

namespace Tests\Feature;

use App\Models\StepEvidence;
use App\Models\User;
use App\UserRole;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class AdminEvidenceExportTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
    }

    public function test_admin_can_stream_utf8_csv_and_formula_like_values_are_escaped(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole(UserRole::Admin->value);
        $member = User::factory()->create(['name' => '=HYPERLINK("https://example.test")']);
        StepEvidence::factory()->create(['user_id' => $member->id]);

        $response = $this->actingAs($admin)->get(route('admin.evidences.export'));
        $content = $response->streamedContent();

        $response->assertOk()
            ->assertHeader('Content-Type', 'text/csv; charset=UTF-8')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringStartsWith("\xEF\xBB\xBF", $content);
        $this->assertStringContainsString('รหัสหลักฐาน', $content);
        $this->assertStringContainsString("'=HYPERLINK", $content);
    }

    public function test_staff_cannot_export_evidence(): void
    {
        $staff = User::factory()->create();
        $staff->assignRole(UserRole::Staff->value);

        $this->actingAs($staff)->get(route('admin.evidences.export'))->assertForbidden();
    }

    public function test_admin_can_open_evidence_review_dashboard(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole(UserRole::Admin->value);

        $this->actingAs($admin)
            ->get(route('admin.evidences'))
            ->assertOk()
            ->assertSee('ศูนย์ตรวจสอบหลักฐาน');
    }
}
