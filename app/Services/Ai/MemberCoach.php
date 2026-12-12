<?php

namespace App\Services\Ai;

use App\Models\User;
use App\Services\WalkingSummary;

final class MemberCoach
{
    public function __construct(private AiService $ai) {}

    public function enabled(): bool
    {
        return config('ai.member_enabled') === true && $this->ai->configuration() === 'ready';
    }

    /** @return array{insight:string,tip:string,cached:bool}|null */
    public function advice(User $member, WalkingSummary $summary): ?array
    {
        if (! $this->enabled() || $summary->recordedWeek < 3) {
            return null;
        }

        // Only send server-controlled categories. No dates, step counts, IDs or free text.
        $coverage = $summary->recordedWeek === 7 ? 'ครบทุกวัน' : 'มีบางวันขาดข้อมูล';
        $achievement = match (true) {
            $summary->goalDays === 0 => 'ยังไม่ถึงเป้าหมายในวันที่มีข้อมูล',
            $summary->goalDays === $summary->recordedWeek => 'ถึงเป้าหมายทุกวันที่มีข้อมูล',
            default => 'ถึงเป้าหมายบางวันที่มีข้อมูล',
        };
        $comparison = match (true) {
            $summary->recordedMonth < 7 || $summary->recordedMonth === $summary->recordedWeek => 'ข้อมูลยังน้อย',
            $summary->weeklyAverage > $summary->monthlyAverage => 'สูงกว่า',
            $summary->weeklyAverage < $summary->monthlyAverage => 'ต่ำกว่า',
            default => 'ใกล้เคียง',
        };
        $prompt = <<<PROMPT
คุณเป็นผู้ช่วยวางแผนการเดินในชีวิตประจำวัน ตอบเป็น JSON เท่านั้น {"insight":"...","tip":"..."}
เขียนภาษาไทยที่เป็นมิตร ช่องละหนึ่งประโยคสั้น ไม่เกิน 180 ตัวอักษร
insight สรุปแนวโน้มที่ทราบเท่านั้น อย่าสรุปว่าวันที่ไม่มีข้อมูลคือไม่ได้เดิน
tip แนะนำวิธีจัดเวลาเดินหรือบันทึกข้อมูลที่ทำได้จริงหนึ่งอย่าง
ห้ามระบุตัวเลข ลิงก์ ชื่อบุคคล รางวัล หรือให้คำแนะนำทางการแพทย์
ข้อมูลสัปดาห์ล่าสุด {$coverage}
ก้าวเฉลี่ยเทียบสัปดาห์ก่อน {$summary->trend()}
ก้าวเฉลี่ยเทียบเดือนล่าสุด {$comparison}
ผลเทียบเป้าหมาย {$achievement}
PROMPT;
        $result = $this->ai->complete('member_coach', $prompt, $member, fn (string $text) => $this->parse($text) !== null);
        if (! $result->successful() || $result->text === null) {
            return null;
        }
        $answer = $this->parse($result->text);

        return $answer === null ? null : $answer + ['cached' => $result->status === 'cached'];
    }

    /** @return array{insight:string,tip:string}|null */
    private function parse(string $text): ?array
    {
        $text = preg_replace('/\A\x60{3}(?:json)?\s*|\s*\x60{3}\z/i', '', $text);
        $answer = json_decode((string) $text, true, 4);
        if (! is_array($answer) || count($answer) !== 2) {
            return null;
        }
        foreach (['insight', 'tip'] as $key) {
            $line = $answer[$key] ?? null;
            if (! is_string($line) || mb_strlen($line) > 180 || ! preg_match('/[ก-ฮ]/u', $line)
                || preg_match('/[\p{N}\p{C}<>@\x60]|[a-z]+\.[a-z]+|https?:|วินิจฉัย|รักษาโรค|รับประทานยา|แคลอรี|คะแนน|รางวัล/iu', $line)) {
                return null;
            }
        }

        return ['insight' => trim($answer['insight']), 'tip' => trim($answer['tip'])];
    }
}
