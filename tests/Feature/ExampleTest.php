<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use RefreshDatabase;

    public function test_home_page_presents_the_health_bank_and_bottom_navigation(): void
    {
        $response = $this->get(route('home'));

        $response->assertOk()
            ->assertSee('เปลี่ยนโหมดสี')
            ->assertSeeText([__('Light'), __('Dark'), __('System')])
            ->assertSee('ทุกก้าวมีความหมาย')
            ->assertSee('ข้อมูลสุขภาพเป็นของคุณ')
            ->assertSeeInOrder(['</main>', 'aria-label="เมนูหลัก"'], false)
            ->assertDontSee('lg:static', false);
    }

    public function test_signed_in_members_can_open_the_dashboard_from_home(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('home'))
            ->assertOk()
            ->assertSee('href="'.route('dashboard').'"', false)
            ->assertSee('ไปยังหน้าหลัก')
            ->assertDontSee('สมัครเข้าร่วมโครงการ');
    }
}
