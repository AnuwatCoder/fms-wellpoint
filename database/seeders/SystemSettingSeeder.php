<?php

namespace Database\Seeders;

use App\Models\SystemSetting;
use Illuminate\Database\Seeder;

class SystemSettingSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $settings = [
            ['group' => 'project', 'key' => 'project.name', 'value' => 'FMS WellPoint', 'description' => 'ชื่อโครงการ', 'is_public' => true],
            ['group' => 'project', 'key' => 'project.year_be', 'value' => 2570, 'description' => 'ปีโครงการ พ.ศ.', 'is_public' => true],
            ['group' => 'project', 'key' => 'project.timezone', 'value' => 'Asia/Bangkok', 'description' => 'เขตเวลาที่ใช้คำนวณวันกิจกรรม', 'is_public' => true],
            ['group' => 'steps', 'key' => 'steps.default_daily_goal', 'value' => 7000, 'description' => 'เป้าหมายจำนวนก้าวเริ่มต้นต่อวัน', 'is_public' => true],
            ['group' => 'steps', 'key' => 'steps.walking_enabled', 'value' => true, 'description' => 'เปิดให้สมาชิกใช้งานระบบนับก้าวสด', 'is_public' => true],
            ['group' => 'points', 'key' => 'points.maximum_walking_points_per_day', 'value' => 5, 'description' => 'คะแนนจากการเดินสูงสุดต่อวัน', 'is_public' => true],
            ['group' => 'privacy', 'key' => 'leaderboard.show_real_name_by_default', 'value' => false, 'description' => 'ค่าเริ่มต้นการแสดงชื่อจริงบนอันดับ', 'is_public' => true],
        ];

        foreach ($settings as $setting) {
            SystemSetting::query()->updateOrCreate(
                ['key' => $setting['key']],
                $setting,
            );
        }
    }
}
