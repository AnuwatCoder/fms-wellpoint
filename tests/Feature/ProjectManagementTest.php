<?php

namespace Tests\Feature;

use App\Actions\Points\RecalculateDailyWellPoints;
use App\Models\Department;
use App\Models\PointRule;
use App\Models\StepEvidence;
use App\Models\StepRecord;
use App\Models\User;
use App\Services\ProjectSettings;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;
use ZipArchive;

class ProjectManagementTest extends TestCase
{
    use LazilyRefreshDatabase;

    private User $admin;

    private User $staff;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $this->admin = User::factory()->create()->assignRole('admin');
        $this->staff = User::factory()->create()->assignRole('staff');
        $this->actingAs($this->admin);
    }

    public function test_department_hierarchy_rejects_cycles_and_duplicate_codes(): void
    {
        $parent = Department::factory()->create();
        $values = ['name' => 'งานทดสอบ', 'code' => 'TEST', 'parent_id' => $parent->id, 'is_active' => 1];
        $this->post(route('admin.departments.save'), $values)->assertRedirect()->assertSessionHasNoErrors();
        $child = Department::query()->where('code', 'TEST')->sole();
        $this->get(route('admin.departments', ['edit' => $child]))->assertOk()->assertSee($parent->name);
        $this->post(route('admin.departments.save'), $values)->assertSessionHasErrors('code');
        $this->post(route('admin.departments.save', $parent), [...$values, 'code' => $parent->code, 'parent_id' => $child->id])->assertSessionHasErrors('parent_id');
        $this->post(route('admin.departments.save', $child), [...$values, 'is_active' => 0])->assertSessionHasNoErrors();
        $this->assertFalse($child->refresh()->is_active);
        $this->assertNull($parent->refresh()->parent_id);
    }

    public function test_adjustments_are_audited_idempotent_private_and_cannot_overdraw_or_increase_redemptions(): void
    {
        $endpoint = route('admin.points.adjust', $this->staff);
        $data = ['request_id' => (string) Str::uuid(), 'amount' => 10, 'reason' => 'เพิ่มคะแนนกิจกรรมเดิน'];
        $this->post(route('admin.points.adjust', $this->admin), $data)->assertNotFound();
        $this->post($endpoint, [...$data, 'reason' => ''])->assertSessionHasErrors('reason');
        $this->post($endpoint, $data)->assertSessionHasNoErrors();
        $this->post($endpoint, $data)->assertSessionHasNoErrors();
        $this->post($endpoint, [...$data, 'amount' => 9])->assertSessionHasErrors('request_id');
        $this->assertDatabaseCount('point_transactions', 1);
        $this->assertDatabaseCount('audit_logs', 1);
        $this->post($endpoint, [...$data, 'request_id' => (string) Str::uuid(), 'amount' => -11])->assertSessionHasErrors('amount');
        $this->post($endpoint, [...$data, 'request_id' => (string) Str::uuid(), 'amount' => -4])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('point_wallets', ['user_id' => $this->staff->id, 'available_points' => 6, 'lifetime_earned_points' => 6, 'redeemed_points' => 0]);
        $this->get(route('admin.points', ['member' => $this->staff]))->assertOk()->assertSee($data['reason']);
        $this->get(route('points.index'))->assertOk()->assertDontSee($data['reason']);
        $this->actingAs($this->staff)->get(route('points.index'))->assertOk()->assertSee($data['reason'])->assertSee('-4');
    }

    public function test_saved_scoring_tier_is_used_in_daily_awards_and_is_visible_to_members(): void
    {
        $today = now(config('wellpoint.display_timezone'))->toDateString();
        $data = ['name' => 'เกณฑ์ทดสอบ', 'minimum_value' => 6000, 'maximum_value' => 7500, 'points' => 15, 'daily_cap' => 12, 'priority' => 1, 'is_active' => 1, 'effective_from' => $today, 'effective_until' => null];
        $this->post(route('admin.rules.save'), [...$data, 'maximum_value' => 5000])->assertSessionHasErrors('maximum_value');
        $this->post(route('admin.rules.save'), $data)->assertRedirect()->assertSessionHasNoErrors();
        $rule = PointRule::query()->sole();
        $this->get(route('admin.rules', ['edit' => $rule]))->assertOk()->assertSee($data['name']);
        $record = StepRecord::factory()->for($this->staff)->create(['activity_date' => $today]);
        $this->assertSame(12, app(RecalculateDailyWellPoints::class)->handle($record)?->amount);
        $this->actingAs($this->staff)->get(route('rules.index'))->assertOk()->assertSee('12 คะแนน');
    }

    public function test_project_settings_and_timeouts_respect_role_and_do_not_expose_credentials(): void
    {
        $this->post(route('admin.settings.save'), ['name' => 'WellPoint ทดสอบ', 'goal' => 6500])->assertSessionHasNoErrors();
        $this->post(route('admin.period.save'), ['year' => 2570, 'start' => '2027-01-01', 'end' => '2026-12-31'])->assertSessionHasErrors('end');
        $this->post(route('admin.period.save'), ['year' => 2570, 'start' => '2027-02-01', 'end' => '2027-12-31'])->assertSessionHasNoErrors();
        $this->get(route('admin.reports'))->assertOk()->assertSee('2027-02-01')->assertSee('WellPoint ทดสอบ');
        $this->assertSame(6500, ProjectSettings::current()['goal']);
        $data = ['http_timeout' => 12, 'http_connect_timeout' => 6];
        $this->post(route('admin.authentik.configure'), $data)->assertForbidden();
        config(['oidc.connections.authentik.client_secret' => 'secret-do-not-share']);
        $this->actingAs(User::factory()->create()->assignRole('super-admin'))->get(route('admin.authentik'))->assertOk()->assertDontSee('secret-do-not-share');
        $this->post(route('admin.authentik.configure'), $data)->assertSessionHasNoErrors();
        $this->assertSame($data, ProjectSettings::timeouts());
    }

    public function test_pending_risky_evidence_links_to_review_and_pagination_starts_at_sixteen(): void
    {
        StepEvidence::factory()->for($this->staff)->create(['risk_level' => 'high', 'risk_score' => 75]);
        StepEvidence::factory()->approved()->create(['risk_level' => 'high', 'risk_score' => 90]);
        $this->get(route('admin.risks'))->assertOk()->assertSee($this->staff->name)->assertSee('75.00')->assertDontSee('90.00');
        Department::factory()->count(15)->create();
        $this->get(route('admin.departments'))->assertDontSee('departments?page=2');
        Department::factory()->create();
        $this->get(route('admin.departments'))->assertSee('departments?page=2');
        $this->get(route('admin.departments', ['page' => 2]))->assertOk()->assertViewHas('items', fn ($items) => $items->count() === 1);
    }

    public function test_department_report_aggregates_each_member_once_and_exports_filtered_data(): void
    {
        $department = Department::factory()->create(['name' => 'ฝ่ายรายงาน & ข้อมูล']);
        $this->staff->update(['department_id' => $department->id]);
        $other = User::factory()->create(['department_id' => $department->id]);
        $today = now(config('wellpoint.display_timezone'));
        foreach ([$this->staff, $other] as $member) {
            StepRecord::factory()->for($member)->create(['activity_date' => $today->toDateString()]);
            StepRecord::factory()->for($member)->create(['activity_date' => $today->subDay()->toDateString()]);
            foreach ([3, 5] as $amount) {
                $this->post(route('admin.points.adjust', $member), ['request_id' => (string) Str::uuid(), 'amount' => $amount, 'reason' => 'ทดสอบรายงาน'])->assertSessionHasNoErrors();
            }
        }
        $filters = ['from' => $today->toDateString(), 'to' => $today->toDateString(), 'group' => 'department'];
        $this->get(route('admin.reports', $filters))->assertOk()->assertViewHas('items', function ($items) use ($department): bool {
            $row = $items->firstWhere('department', $department->name);

            return (int) $row->steps === 14000 && (int) $row->members === 2 && (int) $row->earned === 16;
        });
        $this->get(route('admin.reports.export', ['format' => 'print', ...$filters]))->assertOk()->assertSee('14,000')->assertDontSee($other->name);
        $url = route('admin.reports.export', ['format' => 'excel', ...$filters]);
        $response = $this->get($url)->assertOk()->assertDownload();
        $file = tmpfile();
        fwrite($file, $response->streamedContent());
        $zip = new ZipArchive;
        $this->assertTrue($zip->open(stream_get_meta_data($file)['uri']));
        $sheet = $zip->getFromName('xl/worksheets/sheet1.xml');
        $this->assertNotFalse(simplexml_load_string($sheet));
        $this->assertStringContainsString('ฝ่ายรายงาน &amp; ข้อมูล', $sheet);
        $this->assertStringContainsString('<v>14000</v>', $sheet);
        $zip->close();
        fclose($file);
        $this->actingAs($this->staff->givePermissionTo('reports.view'))->get($url)->assertForbidden();
    }
}
