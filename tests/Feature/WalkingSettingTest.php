<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\WalkingFeature;
use App\UserRole;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class WalkingSettingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
    }

    public function test_admin_can_open_the_walking_setting_page(): void
    {
        $admin = User::factory()->create()->assignRole(UserRole::Admin->value);

        $response = $this->actingAs($admin)->get(route('admin.walking-setting.edit'));

        $response
            ->assertOk()
            ->assertSee('ควบคุมการเริ่มเดินของสมาชิก')
            ->assertSee('เปิดใช้งานอยู่');
    }

    public function test_existing_admin_role_can_open_the_setting_before_permissions_are_resynced(): void
    {
        Role::findByName(UserRole::Admin->value)->revokePermissionTo('settings.manage');
        $admin = User::factory()->create()->assignRole(UserRole::Admin->value);

        $response = $this->actingAs($admin)->get(route('admin.walking-setting.edit'));

        $response
            ->assertOk()
            ->assertSee('ควบคุมการเริ่มเดินของสมาชิก');
    }

    public function test_admin_can_disable_walking_and_the_change_is_audited(): void
    {
        $admin = User::factory()->create()->assignRole(UserRole::Admin->value);

        $response = $this->actingAs($admin)->put(route('admin.walking-setting.update'), [
            'enabled' => '0',
            'key' => 'project.name',
        ]);

        $response
            ->assertRedirect()
            ->assertSessionHas('success', 'ปิดการเริ่มเดินของสมาชิกเรียบร้อยแล้ว');

        $setting = SystemSetting::query()->where('key', WalkingFeature::SETTING_KEY)->sole();
        $this->assertFalse($setting->value);

        $auditLog = AuditLog::query()->where('event', 'walking_feature.updated')->sole();
        $this->assertSame($admin->id, $auditLog->user_id);
        $this->assertSame([
            'previous_enabled' => true,
            'enabled' => false,
        ], $auditLog->new_values);
        $this->assertDatabaseMissing('system_settings', ['key' => 'project.name']);
    }

    public function test_admin_can_enable_walking_again(): void
    {
        $admin = User::factory()->create()->assignRole(UserRole::Admin->value);
        SystemSetting::factory()->create([
            'group' => 'steps',
            'key' => WalkingFeature::SETTING_KEY,
            'value' => false,
        ]);

        $response = $this->actingAs($admin)->put(route('admin.walking-setting.update'), [
            'enabled' => '1',
        ]);

        $response
            ->assertRedirect()
            ->assertSessionHas('success', 'เปิดให้สมาชิกเริ่มเดินเรียบร้อยแล้ว');
        $this->assertTrue(SystemSetting::query()->where('key', WalkingFeature::SETTING_KEY)->sole()->value);
    }

    public function test_staff_cannot_change_the_walking_setting(): void
    {
        $staff = User::factory()->create()->assignRole(UserRole::Staff->value);

        $response = $this->actingAs($staff)->put(route('admin.walking-setting.update'), [
            'enabled' => '0',
        ]);

        $response->assertForbidden();
        $this->assertDatabaseMissing('system_settings', ['key' => WalkingFeature::SETTING_KEY]);
    }

    public function test_walking_setting_requires_a_boolean_status(): void
    {
        $admin = User::factory()->create()->assignRole(UserRole::Admin->value);

        $response = $this->actingAs($admin)->put(route('admin.walking-setting.update'), [
            'enabled' => 'disabled',
        ]);

        $response->assertSessionHasErrors('enabled');
        $this->assertDatabaseMissing('system_settings', ['key' => WalkingFeature::SETTING_KEY]);
    }
}
