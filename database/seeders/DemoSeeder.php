<?php

namespace Database\Seeders;

use App\Models\Department;
use App\Models\PointRule;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\EvidenceLifecycle;
use Carbon\CarbonImmutable;
use Database\Seeders\Demo\ProjectData;
use Database\Seeders\Demo\WalkingData;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Spatie\Permission\Models\Role;
use Throwable;

final class DemoSeeder extends Seeder
{
    private const MARKER = 'demo.wellpoint.installed';

    public function run(): void
    {
        if (! app()->environment('local', 'testing')) {
            throw new RuntimeException('DemoSeeder is only available in local and testing environments.');
        }
        if (SystemSetting::query()->where('key', self::MARKER)->exists()) {
            $this->command?->info('มีข้อมูลทดสอบอยู่แล้ว ข้ามการสร้างซ้ำและคงรหัสผ่านเดิม');

            return;
        }
        if (! extension_loaded('gd')) {
            throw new RuntimeException('DemoSeeder requires the PHP GD extension.');
        }

        $today = CarbonImmutable::today(config('wellpoint.display_timezone'));
        $password = Str::random(20).'!7aZ';
        $walking = app(WalkingData::class);
        $projects = app(ProjectData::class);
        try {
            DB::transaction(function () use ($today, $password, $walking, $projects): void {
                // One installation per database, including when two seed commands overlap.
                SystemSetting::query()->create([
                    'group' => 'demo', 'key' => self::MARKER,
                    'value' => ['date' => $today->toDateString()], 'is_public' => false,
                ]);
                $this->foundation($today);
                $users = $this->accounts($password);
                $walking->seed($users, $today);
                $projects->seed($users, $today);
                app(EvidenceLifecycle::class)->deleteOrRequestReview($users['private']);
            });
        } catch (Throwable $error) {
            // File writes do not participate in the database transaction.
            foreach ([...$walking->files, ...$projects->files] as $path) {
                Storage::disk('local')->delete($path);
            }
            throw $error;
        }

        if (app()->environment('local')) {
            $this->command?->info('สร้างข้อมูลทดสอบแล้ว ใช้ staff@demo.test, admin@demo.test หรือ super@demo.test');
            $this->command?->line('รหัสผ่านบัญชีทดสอบทุกบัญชี (แสดงครั้งเดียว) '.$password);
        }
    }

    private function foundation(CarbonImmutable $today): void
    {
        if (! Role::query()->exists()) {
            $this->call(RolePermissionSeeder::class);
        }
        if (! SystemSetting::query()->where('group', '!=', 'demo')->exists()) {
            $this->call(SystemSettingSeeder::class);
        }
        if (! PointRule::query()->where('rule_type', 'step_tier')->exists()) {
            $this->call(PointRuleSeeder::class);
        }

        // Fill uncovered dates around the demo without changing configured project tiers.
        $from = $today->subDays(29);
        $through = $today->addDays(30);
        $rules = DB::table('point_rules')->where('rule_type', 'step_tier')->where('is_active', true)
            ->select('effective_from', 'effective_until')->get();
        $start = null;
        for ($day = $from; $day->lte($through->addDay()); $day = $day->addDay()) {
            $date = $day->toDateString();
            $covered = $rules->contains(fn (object $rule) => substr($rule->effective_from, 0, 10) <= $date
                && ($rule->effective_until === null || substr($rule->effective_until, 0, 10) >= $date)
            );
            if ($day->lte($through) && ! $covered) {
                $start ??= $date;

                continue;
            }
            if ($start === null) {
                continue;
            }
            foreach (PointRuleSeeder::TIERS as $tier) {
                PointRule::query()->create([
                    ...$tier, 'name' => '[DEMO] '.$tier['name'], 'rule_type' => 'step_tier', 'daily_cap' => 5,
                    'effective_from' => $start, 'effective_until' => $day->subDay()->toDateString(), 'is_active' => true,
                ]);
            }
            $start = null;
        }
    }

    /** @return array<string, User> */
    private function accounts(string $password): array
    {
        $departments = [];
        foreach (['office' => 'งานบริหาร', 'finance' => 'งานการเงิน', 'it' => 'งานเทคโนโลยีสารสนเทศ'] as $key => $name) {
            $departments[$key] = Department::query()->create(['code' => 'DEMO-'.strtoupper($key), 'name' => '[DEMO] '.$name]);
        }
        $users = [];
        foreach ([
            'staff' => ['มะลิ ตัวอย่าง', 'office'],
            'team' => ['ธารา ตัวอย่าง', 'office'],
            'finance' => ['มีนา ตัวอย่าง', 'finance'],
            'it' => ['กานต์ ตัวอย่าง', 'it'],
            'private' => ['นที ตัวอย่าง', 'finance'],
            'new' => ['สมาชิกใหม่ ทดสอบ', 'it'],
            'verify' => ['รอยืนยัน ทดสอบ', 'it'],
            'suspended' => ['ระงับสิทธิ์ ทดสอบ', 'office'],
            'inactive' => ['ปิดใช้งาน ทดสอบ', 'office'],
            'admin' => ['ผู้ตรวจ ทดสอบ', 'office'],
            'super' => ['ผู้ดูแลสูงสุด ทดสอบ', 'it'],
        ] as $key => [$name, $department]) {
            // Never adopt, change credentials or grant roles to a pre-existing account.
            $user = User::query()->create([
                'email' => $key.'@demo.test', 'employee_no' => 'DEMO-'.strtoupper($key),
                'name' => $name, 'department_id' => $departments[$department]->id, 'password' => $password,
                'email_verified_at' => $key === 'verify' ? null : now()->subDays(120),
                'status' => in_array($key, ['inactive', 'suspended'], true) ? $key : 'active',
                'daily_step_goal' => $key === 'team' ? 10000 : 7000,
                'joined_project_at' => now()->subDays(120),
            ]);
            $user->assignRole(match ($key) {
                'admin' => 'admin', 'super' => 'super-admin', default => 'staff',
            });
            $visible = in_array($key, ['staff', 'team', 'finance', 'it'], true);
            $user->profile()->create([
                'preferred_name' => explode(' ', $name)[0], 'leaderboard_opt_in' => $visible,
                'show_real_name_on_leaderboard' => in_array($key, ['team', 'finance', 'it'], true),
                'notification_preferences' => ['in_app' => true, 'push' => false, 'activities' => true, 'achievements' => true, 'rewards' => true],
            ]);
            $user->consentRecords()->create([
                'consent_type' => 'leaderboard', 'document_version' => 'demo-1', 'document_sha256' => hash('sha256', 'demo-leaderboard-1'),
                'is_granted' => $visible, 'granted_at' => $visible ? now()->subDays(120) : null,
            ]);
            $users[$key] = $user;
        }

        return $users;
    }
}
