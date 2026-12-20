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
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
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

    public function test_review_queue_returns_to_the_previous_page_after_the_last_pending_item_is_reviewed(): void
    {
        $reviewer = User::factory()->create()->assignRole(UserRole::Admin->value);
        $member = User::factory()->create();
        StepEvidence::factory()->for($member)->count(15)->create(['file_path' => '']);
        $last = StepEvidence::factory()->for($member)->create(['file_path' => '', 'confirmed_steps' => 12345]);

        Livewire::actingAs($reviewer)->test('pages::admin.evidences')
            ->assertDontSeeHtml('wire:key="review-'.$last->id.'"')
            ->call('nextPage')
            ->assertSeeHtml('wire:key="review-'.$last->id.'"')
            ->set("reviewNotes.{$last->id}", 'ภาพไม่ชัด')
            ->call('reject', $last->id)
            ->assertHasNoErrors()
            ->assertSet('paginators.page', 1)
            ->assertDontSeeHtml('wire:key="review-'.$last->id.'"')
            ->assertDontSeeHtml('wire:click="nextPage')
            ->assertDontSee('ไม่พบหลักฐานตามตัวกรอง');
    }

    public function test_review_page_offers_an_in_page_preview_only_for_available_images(): void
    {
        $reviewer = User::factory()->create();
        $reviewer->assignRole(UserRole::Admin->value);
        $available = StepEvidence::factory()->create();
        $removed = StepEvidence::factory()->create(['file_path' => '']);
        $url = URL::temporarySignedRoute('steps.evidence.file', now()->addMinutes(10), ['evidence' => $available->id]);

        $this->actingAs($reviewer)->get(route('admin.evidences'))
            ->assertOk()
            ->assertSeeHtml('aria-haspopup="dialog"')
            ->assertSeeHtml('data-url="'.e($url).'"')
            ->assertDontSeeHtml('href="'.e($url).'"')
            ->assertDontSee(route('steps.evidence.file', $removed))
            ->assertSee('ลบภาพแล้ว');
    }

    public function test_admin_can_correct_steps_during_approval_and_only_the_corrected_count_earns_points(): void
    {
        $reviewer = User::factory()->create();
        $reviewer->assignRole(UserRole::Admin->value);
        $evidence = StepEvidence::factory()->create(['confirmed_steps' => 17000, 'ocr_steps' => 7100]);
        $other = StepEvidence::factory()->create(['confirmed_steps' => 9000]);

        Livewire::actingAs($reviewer)->test('pages::admin.evidences')
            ->assertSee('จำนวนก้าวที่อนุมัติ')
            ->assertSet("approvedSteps.{$evidence->id}", 17000)
            ->set("approvedSteps.{$evidence->id}", '7000')
            ->set("reviewNotes.{$evidence->id}", 'แก้ตามภาพ')
            ->call('approve', $evidence->id)
            ->assertHasNoErrors()
            ->assertSet("approvedSteps.{$other->id}", 9000);

        $evidence->refresh();
        $this->assertSame('approved', $evidence->status->value);
        $this->assertSame(7000, $evidence->confirmed_steps);
        $this->assertSame(7100, $evidence->ocr_steps);
        $this->assertSame('แก้ตามภาพ', $evidence->review_note);
        $this->assertSame('pending', $other->refresh()->status->value);
        $record = StepRecord::query()->sole();
        $this->assertSame(7000, $record->total_steps);
        $this->assertSame(7000, $record->verified_steps);
        $this->assertSame(3, PointWallet::query()->sole()->available_points);
        $log = $evidence->auditLogs()->sole();
        $this->assertSame($reviewer->id, $log->user_id);
        $this->assertSame(17000, $log->old_values['confirmed_steps']);
        $this->assertSame(7000, $log->new_values['confirmed_steps']);
    }

    public function test_a_stale_review_cannot_replace_another_admins_correction(): void
    {
        $reviewer = User::factory()->create();
        $reviewer->assignRole(UserRole::Admin->value);
        $otherReviewer = User::factory()->create();
        $otherReviewer->assignRole(UserRole::SuperAdmin->value);
        $evidence = StepEvidence::factory()->create();
        $page = Livewire::actingAs($reviewer)->test('pages::admin.evidences');

        app(ReviewStepEvidence::class)->approve($otherReviewer, $evidence, approvedSteps: 10000);

        $page->call('approve', $evidence->id)->assertHasErrors('review');
        $this->assertSame(10000, $evidence->refresh()->confirmed_steps);
        $this->assertSame(5, PointWallet::query()->sole()->available_points);
        $this->assertSame(1, $evidence->auditLogs()->count());
    }

    #[DataProvider('invalidStepCounts')]
    public function test_invalid_step_corrections_leave_the_submission_pending(string $steps, string $rule): void
    {
        config(['wellpoint.evidence.max_steps' => 50000]);
        $reviewer = User::factory()->create();
        $reviewer->assignRole(UserRole::Admin->value);
        $evidence = StepEvidence::factory()->create();
        $field = "approvedSteps.{$evidence->id}";

        Livewire::actingAs($reviewer)->test('pages::admin.evidences')
            ->set($field, $steps)
            ->call('approve', $evidence->id)
            ->assertHasErrors([$field => $rule]);

        $this->assertSame('pending', $evidence->refresh()->status->value);
        $this->assertSame(7000, $evidence->confirmed_steps);
        $this->assertDatabaseCount(StepRecord::class, 0);
        $this->assertDatabaseCount(PointTransaction::class, 0);
    }

    /** @return array<string, array{string, string}> */
    public static function invalidStepCounts(): array
    {
        return [
            'empty' => ['', 'required'],
            'fractional' => ['1000.5', 'integer'],
            'negative' => ['-1', 'between'],
            'over limit' => ['50001', 'between'],
        ];
    }

    public function test_rejection_discards_step_edits_and_does_not_create_steps_or_points(): void
    {
        $reviewer = User::factory()->create();
        $reviewer->assignRole(UserRole::Admin->value);
        $evidence = StepEvidence::factory()->create();

        Livewire::actingAs($reviewer)->test('pages::admin.evidences')
            ->set("approvedSteps.{$evidence->id}", '8000')
            ->set("reviewNotes.{$evidence->id}", 'วันที่ในภาพไม่ตรงกับรายการ')
            ->call('reject', $evidence->id)
            ->assertHasNoErrors();

        $this->assertSame('rejected', $evidence->refresh()->status->value);
        $this->assertSame(7000, $evidence->confirmed_steps);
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
