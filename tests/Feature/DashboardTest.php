<?php

namespace Tests\Feature;

use App\Models\PointWallet;
use App\Models\StepRecord;
use App\Models\User;
use App\Services\DashboardMetrics;
use App\UserRole;
use Carbon\CarbonImmutable;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_the_login_page(): void
    {
        $response = $this->get(route('dashboard'));
        $response->assertRedirect(route('login'));
    }

    public function test_authenticated_users_can_visit_the_dashboard(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $response = $this->get(route('dashboard'));
        $response->assertOk()
            ->assertSee('เปลี่ยนโหมดสี')
            ->assertSeeText([__('Light'), __('Dark'), __('System')])
            ->assertSee('สุขภาพของฉันวันนี้')
            ->assertSee('ยังไม่มีหลักฐานจำนวนก้าว');
    }

    public function test_members_submit_step_evidence_without_live_tracking(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $user = User::factory()->create()->assignRole(UserRole::Staff->value);

        $response = $this->actingAs($user)->get(route('dashboard'));

        $response
            ->assertOk()
            ->assertSeeInOrder(['สุขภาพของฉันวันนี้', route('steps.evidence'), 'ส่งหลักฐานจำนวนก้าว', 'แนวโน้มจำนวนก้าว'])
            ->assertSeeInOrder(['เมนูหลักบนมือถือ', route('steps.evidence'), 'ส่งหลักฐาน'])
            ->assertDontSee(['เริ่มเดิน', 'นับก้าวสด', '/steps/walking']);

        $this->get('/steps/walking')->assertNotFound();
        $this->postJson('/steps/walking-sessions')->assertNotFound();
    }

    public function test_dashboard_escapes_the_authenticated_users_name(): void
    {
        $user = User::factory()->create([
            'name' => "ผู้ใช้ <script>alert('xss')</script>",
        ]);

        $response = $this->actingAs($user)->get(route('dashboard'));

        $response->assertOk()
            ->assertSee($user->name)
            ->assertDontSee("<script>alert('xss')</script>", false);
    }

    public function test_chart_and_activity_rings_distinguish_missing_days_from_verified_zero(): void
    {
        $user = User::factory()->create(['daily_step_goal' => 7000]);
        $today = CarbonImmutable::today(config('wellpoint.display_timezone'));
        foreach ([0 => 8200, 1 => 0, 6 => 6000, 7 => 7300, 29 => 7500] as $ago => $steps) {
            StepRecord::factory()->for($user)->create([
                'activity_date' => $today->subDays($ago)->toDateString(),
                'verified_steps' => $steps,
                'total_steps' => $steps,
            ]);
        }

        $metrics = app(DashboardMetrics::class)->forUser($user);
        $this->assertCount(30, $metrics['chart']['labels']);
        $this->assertSame([6000, null, null, null, null, 0, 8200], array_slice($metrics['chart']['values'], -7));
        $this->assertSame(1, $metrics['walkingSummary']->goalDays);
        $this->assertSame(5, $metrics['walkingSummary']->recordedMonth);
        $this->actingAs($user)->get(route('dashboard'))->assertOk()
            ->assertSee('สรุปสุขภาพ')->assertSee('ช่วงเวลาของกราฟ')
            ->assertSee('7 วัน')->assertSee('30 วัน')->assertSee('8,200');
    }

    public function test_dashboard_uses_only_verified_step_records_and_real_wallet_totals(): void
    {
        $user = User::factory()->create();
        StepRecord::factory()->create([
            'user_id' => $user->id,
            'activity_date' => CarbonImmutable::now((string) config('wellpoint.display_timezone'))->toDateString(),
            'total_steps' => 8123,
            'verified_steps' => 8123,
        ]);
        PointWallet::factory()->create([
            'user_id' => $user->id,
            'available_points' => 3,
            'lifetime_earned_points' => 3,
        ]);

        $this->assertSame(
            CarbonImmutable::now((string) config('wellpoint.display_timezone'))->toDateString(),
            StepRecord::query()->sole()->activity_date->toDateString(),
        );
        $this->assertSame(8123, StepRecord::query()->sole()->verified_steps);
        $this->assertSame(8123, app(DashboardMetrics::class)->forUser($user)['todaySteps']);

        $response = $this->actingAs($user)->get(route('dashboard'));

        $response->assertOk()
            ->assertSee('8,123')
            ->assertSee('คะแนนใช้ได้');
    }
}
