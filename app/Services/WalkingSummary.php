<?php

namespace App\Services;

use App\Models\StepRecord;
use App\Models\User;
use Carbon\CarbonImmutable;

final readonly class WalkingSummary
{
    /** @var list<int|null> */
    public array $week;

    public ?int $weeklyAverage;

    public ?int $monthlyAverage;

    public ?int $previousAverage;

    public ?int $changePercent;

    public ?int $suggestedGoal;

    public int $recordedWeek;

    public int $recordedMonth;

    public int $goalDays;

    public int $todaySteps;

    /** @param list<int|null> $days Last 30 calendar days, oldest first. A missing observation is not zero. */
    private function __construct(public int $goal, public array $days)
    {
        $this->week = array_slice($days, -7);
        $this->todaySteps = $days[29] ?? 0;
        $month = collect($days)->filter(fn ($value) => $value !== null);
        $week = collect($this->week)->filter(fn ($value) => $value !== null);
        $previous = collect(array_slice($days, -14, 7))->filter(fn ($value) => $value !== null);
        $this->recordedWeek = $week->count();
        $this->recordedMonth = $month->count();
        $this->goalDays = $week->filter(fn ($steps) => $steps >= $goal)->count();
        $this->weeklyAverage = $week->isEmpty() ? null : (int) round($week->avg());
        $this->monthlyAverage = $month->isEmpty() ? null : (int) round($month->avg());
        $this->previousAverage = $previous->isEmpty() ? null : (int) round($previous->avg());
        $this->changePercent = $week->count() >= 3 && $previous->count() >= 3 && $this->previousAverage > 0
            ? (int) round(($this->weeklyAverage / $this->previousAverage - 1) * 100) : null;
        $median = $week->median();
        $this->suggestedGoal = $week->count() >= 3 && $median > 0
            ? min((int) config('wellpoint.evidence.max_steps'), max(100, (int) round($median, -2))) : null;
    }

    public static function forUser(User $member): self
    {
        $today = CarbonImmutable::today(config('wellpoint.display_timezone'));
        $records = $member->stepRecords()
            ->whereDate('activity_date', '>=', $today->subDays(29)->toDateString())
            ->whereDate('activity_date', '<=', $today->toDateString())
            ->get(['activity_date', 'verified_steps', 'verified_at']);

        return self::fromRecords($member, $records, $today);
    }

    /** @param iterable<StepRecord> $records */
    public static function fromRecords(User $member, iterable $records, CarbonImmutable $today): self
    {
        $byDate = [];
        foreach ($records as $record) {
            if ($record->verified_steps > 0 || $record->verified_at !== null) {
                $byDate[$record->activity_date->toDateString()] = $record->verified_steps;
            }
        }
        $days = [];
        for ($ago = 29; $ago >= 0; $ago--) {
            $days[] = $byDate[$today->subDays($ago)->toDateString()] ?? null;
        }

        return new self(max(1, $member->daily_step_goal), $days);
    }

    public function trend(): string
    {
        return match (true) {
            $this->changePercent === null => 'ข้อมูลยังไม่พอเปรียบเทียบ',
            $this->changePercent > 0 => 'เพิ่มขึ้น',
            $this->changePercent < 0 => 'ลดลง',
            default => 'ใกล้เคียงเดิม',
        };
    }

    public function insight(): string
    {
        if ($this->recordedWeek === 0) {
            return 'ยังไม่มีข้อมูลก้าวที่ยืนยันใน 7 วันล่าสุด';
        }
        if ($this->changePercent === null) {
            return 'มีข้อมูล '.$this->recordedWeek.' วันในสัปดาห์ล่าสุด ทำได้ถึงเป้าหมายปัจจุบัน '.$this->goalDays.' วัน';
        }

        return 'ก้าวเฉลี่ย'.$this->trend().($this->changePercent ? ' '.abs($this->changePercent).'%' : '').' เทียบกับ 7 วันก่อนหน้า';
    }

    public function tip(): string
    {
        return match (true) {
            $this->recordedWeek < 3 => 'ลองส่งหลักฐานจากแอปนับก้าวให้มีข้อมูลยืนยันอย่างน้อย 3 วันใน 7 วันล่าสุด เพื่อดูเป้าหมายที่แนะนำ',
            $this->goalDays === 7 => 'คุณถึงเป้าหมายครบทุกวันแล้ว ลองจดว่าช่วงเวลาไหนเหมาะกับการเดินของคุณที่สุด แล้วเก็บไว้เป็นกิจวัตร',
            $this->goalDays === 0 => 'ลองเทียบเป้าหมายกับจำนวนก้าวที่ทำได้เป็นประจำ แล้วเลือกเป้าหมายที่เข้ากับตารางของคุณ',
            $this->todaySteps >= $this->goal => 'วันนี้ถึงเป้าหมายแล้ว ลองวางแผนช่วงเวลาเดินสำหรับวันพรุ่งนี้ไว้ล่วงหน้า',
            default => 'ลองเลือกช่วงเวลาที่สะดวกในแต่ละวัน เช่น หลังพักกลางวัน แล้วใช้ช่วงนั้นเป็นเวลาเดินประจำ',
        };
    }
}
