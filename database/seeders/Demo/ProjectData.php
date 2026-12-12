<?php

namespace Database\Seeders\Demo;

use App\Models\ActivityCategory;
use App\Models\Badge;
use App\Models\Challenge;
use App\Models\HealthActivity;
use App\Models\Reward;
use App\Models\User;
use App\Services\ActivityService;
use App\Services\ChallengeService;
use App\Services\ProjectQr;
use App\Services\RewardService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

final class ProjectData
{
    /** @var list<string> */
    public array $files = [];

    public function __construct(
        private ActivityService $activities,
        private ChallengeService $challenges,
        private RewardService $rewards,
    ) {}

    /** @param array<string, User> $users */
    public function seed(array $users, CarbonImmutable $today): void
    {
        $this->activities($users, $today);
        $this->challenges($users, $today);
        $users['staff']->unreadNotifications()->update(['read_at' => now()]);
        $this->rewards($users['staff'], $users['admin'], $today);
    }

    /** @param array<string, User> $users */
    private function activities(array $users, CarbonImmutable $today): void
    {
        $categories = [];
        foreach (['move' => 'ออกกำลังกาย', 'care' => 'ดูแลสุขภาพ', 'community' => 'กิจกรรมส่วนรวม', 'past' => 'โครงการเดิม'] as $key => $name) {
            $categories[$key] = ActivityCategory::query()->create([
                'slug' => 'demo-'.$key, 'name' => '[DEMO] '.$name, 'is_active' => $key !== 'past',
            ]);
        }

        foreach ([
            ['yoga', 'โยคะหลังเลิกงาน', 'move', 'photo', 'weekly', 'manual', 6, 'published'],
            ['park', 'เดินรอบสวนกับเพื่อน', 'community', 'qr_code', 'daily', 'automatic', 4, 'published'],
            ['steps', 'เดินครบ 7,000 ก้าว', 'move', 'step_count', 'daily', 'automatic', 3, 'published'],
            ['water', 'ดื่มน้ำครบตามเป้าหมาย', 'care', 'manual_check_in', 'daily', 'automatic', 2, 'published'],
            ['rest', 'พักสายตาระหว่างวัน', 'care', 'manual_check_in', 'monthly', 'risk_based', 2, 'published'],
            ['volunteer', 'จิตอาสาพัฒนาคณะ', 'community', 'admin_confirmation', 'unlimited', 'manual', 8, 'published'],
            ['workshop', 'อบรมโภชนาการ', 'care', 'qr_code', 'once', 'automatic', 5, 'published'],
            ['next', 'คลาสยืดเหยียด', 'move', 'photo', 'weekly', 'manual', 3, 'draft'],
            ['old', 'วิ่งการกุศลครั้งก่อน', 'past', 'qr_code', 'once', 'automatic', 10, 'archived'],
        ] as [$key, $name, $category, $type, $frequency, $approval, $points, $status]) {
            HealthActivity::query()->create([
                'slug' => 'demo-'.$key, 'name' => '[DEMO] '.$name, 'activity_category_id' => $categories[$category]->id,
                'evidence_type' => $type, 'frequency' => $frequency, 'approval_mode' => $approval,
                'points' => $points, 'maximum_points' => 30, 'status' => $status,
                'starts_at' => $today->subDays(7)->utc(), 'ends_at' => $today->addDays(45)->endOfDay()->utc(),
                'configuration' => ['minimum_steps' => $type === 'step_count' ? 7000 : 1],
            ]);
        }

        foreach ([
            ['staff', 'water', 'approved'], ['private', 'water', 'approved'], ['team', 'park', 'approved'], ['it', 'steps', 'approved'],
            ['finance', 'rest', 'pending'], ['staff', 'volunteer', 'rejected'],
            ['team', 'yoga', 'approved'], ['staff', 'yoga', 'pending'],
        ] as [$account, $key, $outcome]) {
            $item = HealthActivity::query()->where('slug', 'demo-'.$key)->firstOrFail();
            // The repeated yoga card intentionally exercises duplicate-image review.
            $photo = $key === 'yoga' ? WalkingData::image($users['team'], $today->toDateString(), 'YOGA CLASS') : null;
            $code = $item->evidence_type === 'qr_code' ? ProjectQr::activity($item) : null;
            $row = $this->activities->submit($users[$account], $item->id, (string) Str::uuid(), $photo, $code);
            if ($row->evidence_path) {
                $this->files[] = $row->evidence_path;
            }
            if ($row->status === 'pending' && $outcome !== 'pending') {
                $this->activities->review($users['admin'], $row->id, $outcome === 'approved',
                    $outcome === 'rejected' ? 'ไม่พบชื่อในรายชื่อผู้ร่วมกิจกรรม' : 'ตรวจสอบเรียบร้อย');
            }
        }
    }

    /** @param array<string, User> $users */
    private function challenges(array $users, CarbonImmutable $today): void
    {
        foreach ([
            ['verified_steps', 'นักเดินหมื่นก้าว', 10000],
            ['activity_count', 'เริ่มกิจกรรมแรก', 1],
            ['completed_challenges', 'พิชิตภารกิจแรก', 1],
            ['streak_days', 'เดินต่อเนื่องหนึ่งสัปดาห์', 7],
            ['wellpoints', 'นักสะสมคะแนน', 200],
        ] as [$metric, $name, $target]) {
            Badge::query()->create([
                'key' => 'demo-'.$metric, 'name' => '[DEMO] '.$name,
                'description' => ChallengeService::METRICS[$metric] ?? 'จำนวนภารกิจที่สำเร็จ',
                'rule_configuration' => compact('metric', 'target'), 'is_active' => true,
            ]);
        }

        foreach ([
            ['daily', 'ก้าวแรกของวันนี้', 'individual', 'verified_steps', 7000, $today, $today, ['staff', 'it']],
            ['weekly', 'รวมพลคนรักเดิน', 'team', 'verified_steps', 150000, $today->subDays(2), $today->addDays(4), ['staff', 'team', 'it']],
            ['monthly', 'สะสมแต้มประจำหน่วยงาน', 'department', 'wellpoints', 250, $today, $today->addMonthNoOverflow()->subDay(), ['staff', 'team', 'finance']],
            ['custom', 'ร่วมกิจกรรมให้ครบ 5 ครั้ง', 'individual', 'activity_count', 5, $today->subDays(3), $today->addDays(14), ['staff']],
            ['weekly', 'เดินสม่ำเสมอ 5 วัน', 'individual', 'streak_days', 5, $today, $today->addDays(6), []],
        ] as [$period, $name, $scope, $metric, $target, $start, $end, $participants]) {
            $challenge = Challenge::query()->create([
                'slug' => 'demo-'.$scope.'-'.$metric, 'name' => '[DEMO] '.$name, 'status' => 'published',
                'period_type' => $period, 'scope_type' => $scope, 'metric' => $metric, 'target_value' => $target,
                'starts_at' => $start->utc(), 'ends_at' => $end->endOfDay()->utc(), 'bonus_points' => 20,
            ]);
            foreach ($participants as $account) {
                $team = $challenge->scope_type === 'team' ? ($account === 'it' ? 'ทีมฟ้า' : 'ทีมเขียว') : null;
                $this->challenges->join($users[$account], $challenge->id, $team);
            }
        }
        foreach (['staff', 'team', 'finance', 'it', 'private'] as $account) {
            $this->challenges->refresh($users[$account]->id);
        }
    }

    private function rewards(User $member, User $admin, CarbonImmutable $today): void
    {
        foreach ([
            ['CUP', 'แก้วเก็บอุณหภูมิ', 10, 12],
            ['BAG', 'กระเป๋าผ้า', 5, 8],
            ['MAT', 'เสื่อโยคะ', 30, 1],
            ['HAT', 'หมวกวิ่ง', 20, 0],
            ['WATCH', 'นาฬิกาออกกำลังกาย', 500, 2],
            ['TOWEL', 'ผ้าขนหนูรุ่นเก่า', 8, 4],
        ] as [$sku, $name, $cost, $stock]) {
            $reward = Reward::query()->create([
                'sku' => 'DEMO-'.$sku, 'name' => '[DEMO] '.$name, 'is_active' => $sku !== 'TOWEL',
                'points_cost' => $cost, 'stock_quantity' => $stock,
                'available_from' => $today->subDays(7)->utc(), 'available_until' => $today->addDays(60)->utc(),
            ]);
            if (in_array($sku, ['CUP', 'BAG'], true)) {
                $pickup = $this->rewards->redeem($member, $reward->id, (string) Str::uuid(), $cost);
                if ($sku === 'BAG') {
                    $this->rewards->collect($admin, ProjectQr::pickup($pickup));
                }
            }
        }
    }
}
