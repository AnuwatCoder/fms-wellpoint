<?php

namespace Tests\Feature\Steps;

use App\Actions\Steps\ReviewStepEvidence;
use App\Models\PointTransaction;
use App\Models\PointWallet;
use App\Models\StepEvidence;
use App\Models\StepRecord;
use App\Models\User;
use App\UserRole;
use Database\Seeders\PointRuleSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class ReviewStepEvidenceTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RolePermissionSeeder::class, PointRuleSeeder::class]);
        $this->travelTo(now()->setDate(2027, 1, 10)->setTime(10, 0));
    }

    public function test_approval_is_transactional_idempotent_and_only_awards_the_positive_daily_delta(): void
    {
        $member = User::factory()->create();
        $reviewer = User::factory()->create();
        $reviewer->assignRole(UserRole::Admin->value);
        $evidence = StepEvidence::factory()->create([
            'user_id' => $member->id,
            'evidence_date' => '2027-01-10',
            'confirmed_steps' => 7000,
            'ocr_steps' => 7000,
        ]);
        $action = app(ReviewStepEvidence::class);

        $action->approve($reviewer, $evidence);
        $action->approve($reviewer, $evidence->refresh());

        $record = StepRecord::query()->sole();
        $wallet = PointWallet::query()->sole();
        $this->assertSame(7000, $record->verified_steps);
        $this->assertSame(3, $wallet->available_points);
        $this->assertDatabaseCount(PointTransaction::class, 1);

        $higherEvidence = StepEvidence::factory()->create([
            'user_id' => $member->id,
            'evidence_date' => '2027-01-10',
            'confirmed_steps' => 10000,
            'ocr_steps' => 10000,
        ]);
        $action->approve($reviewer, $higherEvidence);

        $this->assertSame(10000, $record->refresh()->verified_steps);
        $this->assertSame(5, $wallet->refresh()->available_points);
        $this->assertSame([2, 3], PointTransaction::query()->pluck('amount')->sort()->values()->all());
    }

    public function test_rejection_does_not_create_steps_or_points(): void
    {
        $reviewer = User::factory()->create();
        $reviewer->assignRole(UserRole::Admin->value);
        $evidence = StepEvidence::factory()->create();

        app(ReviewStepEvidence::class)->reject($reviewer, $evidence, 'วันที่ในภาพไม่ตรงกับรายการ');

        $this->assertSame('rejected', $evidence->refresh()->status->value);
        $this->assertDatabaseCount(StepRecord::class, 0);
        $this->assertDatabaseCount(PointTransaction::class, 0);
    }

    public function test_staff_cannot_open_admin_review_page(): void
    {
        $staff = User::factory()->create();
        $staff->assignRole(UserRole::Staff->value);

        $this->actingAs($staff)->get(route('admin.evidences'))->assertForbidden();
    }
}
