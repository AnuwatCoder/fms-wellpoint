<?php

namespace Tests\Feature;

use App\Models\PointWallet;
use App\Models\StepRecord;
use App\Models\User;
use App\Services\DashboardMetrics;
use Carbon\CarbonImmutable;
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
            ->assertSee('สุขภาพของฉันวันนี้')
            ->assertSee('ยังไม่มีหลักฐานจำนวนก้าว');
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
