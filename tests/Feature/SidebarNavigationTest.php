<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SidebarNavigationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
    }

    public function test_staff_only_see_member_and_account_navigation(): void
    {
        $user = User::factory()->create()->assignRole('staff');

        $this->actingAs($user)->get(route('dashboard'))->assertOk()
            ->assertSeeInOrder(['เมนูผู้ใช้ทั่วไป', 'ส่งหลักฐานจำนวนก้าว', 'กิจกรรมสุขภาพ', 'แลกรางวัล', 'บัญชีของฉัน', 'โปรไฟล์'])
            ->assertDontSee('เมนูผู้ดูแลระบบ')
            ->assertDontSee('href="'.url('/admin').'/', false);
    }

    public function test_admin_pages_expand_the_admin_group_with_all_management_links(): void
    {
        $user = User::factory()->create()->assignRole('admin');

        foreach ([route('admin.participants.index'), route('admin.evidences'), route('project.admin', 'categories')] as $url) {
            $response = $this->actingAs($user)->get($url)->assertOk();
            $response->assertDontSee(['ตั้งค่าการเดิน', '/admin/walking-setting']);
            $response->assertSeeInOrder([
                'เมนูผู้ใช้ทั่วไป', 'ภารกิจและเหรียญ', 'เมนูผู้ดูแลระบบ',
                route('admin.participants.index'), 'จัดการผู้เข้าร่วม',
                route('admin.evidences'), route('project.admin', 'categories'),
                route('project.admin', 'activities'), route('project.admin', 'challenges'),
                route('project.admin', 'badges'), route('project.admin', 'rewards'), 'บัญชีของฉัน',
            ]);
            $adminGroup = str($response->getContent())->before('เมนูผู้ดูแลระบบ')->afterLast('<details')->before('>');
            $this->assertTrue($adminGroup->contains(' open'));
        }
    }

    public function test_admin_cannot_enable_live_tracking(): void
    {
        $admin = User::factory()->create()->assignRole('admin');

        $this->actingAs($admin)->get('/admin/walking-setting')->assertNotFound();
        $this->put('/admin/walking-setting', ['enabled' => '1'])->assertNotFound();
    }

    public function test_management_permissions_are_independent_of_evidence_review(): void
    {
        $user = User::factory()->create()->assignRole('staff')->givePermissionTo('rewards.manage');

        $this->actingAs($user)->get(route('dashboard'))->assertOk()
            ->assertSeeInOrder(['เมนูผู้ใช้ทั่วไป', 'เมนูผู้ดูแลระบบ', route('project.admin', 'rewards'), 'บัญชีของฉัน'])
            ->assertDontSee(route('admin.evidences'))
            ->assertDontSee(route('project.admin', 'categories'))
            ->assertDontSee(route('project.admin', 'activities'))
            ->assertDontSee(route('project.admin', 'badges'))
            ->assertDontSee(route('project.admin', 'challenges'));
    }
}
