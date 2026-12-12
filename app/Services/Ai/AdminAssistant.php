<?php

namespace App\Services\Ai;

use App\Enums\RiskLevel;
use App\Models\ActivitySubmission;
use App\Models\StepEvidence;
use App\Models\User;
use App\Services\ActivityService;
use App\Services\ChallengeService;

final class AdminAssistant
{
    public const THEMES = [
        'movement' => 'ขยับร่างกายระหว่างวัน',
        'walking' => 'เดินในชีวิตประจำวัน',
        'break' => 'พักจากหน้าจอ',
        'water' => 'ดื่มน้ำระหว่างวัน',
    ];

    public function __construct(private AiService $ai) {}

    public function enabled(): bool
    {
        return config('ai.admin_enabled') === true && $this->ai->configuration() === 'ready';
    }

    /** @return list<string> */
    public static function checks(StepEvidence|ActivitySubmission $item): array
    {
        if ($item instanceof ActivitySubmission) {
            $checks = [match ($item->submission_data['mode'] ?? null) {
                'photo' => 'เทียบภาพกับเงื่อนไขของกิจกรรม',
                'qr_code' => 'ตรวจว่าจุดเช็กอินตรงกับกิจกรรม',
                'step_count' => 'เทียบยอดก้าวที่บันทึกไว้กับเกณฑ์กิจกรรม',
                'manual_check_in' => 'ตรวจช่วงเวลาและรอบการเช็กอินด้วยตนเอง',
                default => 'ตรวจการเข้าร่วมตามเงื่อนไขกิจกรรม',
            }];
            if ($item->risk_level === 'high') {
                $checks[] = 'ตรวจที่มาของภาพซ้ำและบริบทการเข้าร่วม';
            }

            return $checks;
        }

        // These are observable discrepancies, not a reconstruction of the original risk score.
        $checks = [];
        if ($item->ocr_date === null) {
            $checks[] = 'ไม่มีวันที่จาก OCR ให้ดูวันที่บนภาพ';
        } elseif (! $item->ocr_date->isSameDay($item->evidence_date)) {
            $checks[] = 'วันที่จาก OCR ต่างจากวันที่สมาชิกระบุ';
        }
        if ($item->ocr_steps === null) {
            $checks[] = 'ไม่มียอดก้าวจาก OCR ให้ดูยอดบนภาพ';
        } elseif ($item->ocr_steps !== $item->confirmed_steps) {
            $checks[] = 'ยอดก้าวจาก OCR ต่างจากยอดที่สมาชิกยืนยัน';
        }
        if ($item->ocr_confidence !== null && (float) $item->ocr_confidence < StepEvidence::OCR_CONFIDENCE_THRESHOLD) {
            $checks[] = 'ความมั่นใจของ OCR ต่ำ ควรอ่านภาพต้นฉบับ';
        }
        if ($item->risk_level === RiskLevel::High) {
            $checks[] = 'ระบบแจ้งความเสี่ยงสูง ควรทบทวนหลักฐานอย่างละเอียด';
        }

        return $checks ?: ['เทียบวันที่และยอดก้าวกับภาพต้นฉบับอีกครั้ง'];
    }

    /** @return array{source:string,title:string,body:string} */
    public function review(User $actor, StepEvidence|ActivitySubmission $item, bool $useAi): array
    {
        $steps = $item instanceof StepEvidence;
        $checks = self::checks($item);
        $context = ($steps ? 'หลักฐานก้าว' : 'การเข้าร่วมกิจกรรม').' · '.implode(' · ', $checks);
        $instructions = 'title เป็นคำแนะนำให้ผู้ตรวจเทียบหลักฐานกับเงื่อนไขตามประเด็นที่ให้ body เป็นหมายเหตุสุภาพถึงสมาชิกเพื่อขอให้ตรวจสอบเฉพาะประเด็นดังกล่าว ห้ามอ้างว่าเห็นภาพหรือยืนยันข้อผิดพลาด ห้ามชี้ผลตัดสินหรือกล่าวหา';
        if ($item instanceof StepEvidence) {
            $dateMatches = $item->ocr_date?->isSameDay($item->evidence_date);
            $stepsMatch = $item->ocr_steps === $item->confirmed_steps;
            $subject = match (true) {
                $dateMatches && ! $stepsMatch => 'จำนวนก้าว',
                ! $dateMatches && $stepsMatch => 'วันที่',
                default => 'วันที่และจำนวนก้าว',
            };
            $note = "กรุณาตรวจสอบ{$subject}ที่ระบุให้ตรงกับภาพจากแอปนับก้าว";
        } else {
            $note = match ($item->submission_data['mode'] ?? null) {
                'photo' => 'กรุณาตรวจสอบว่าภาพที่ส่งแสดงการเข้าร่วมกิจกรรมตามเงื่อนไข',
                'manual_check_in', 'qr_code' => 'กรุณาตรวจสอบว่าการเช็กอินตรงกับกิจกรรมและรอบที่เข้าร่วม',
                'step_count' => 'กรุณาตรวจสอบยอดก้าวที่ยืนยันแล้วเทียบกับเกณฑ์ของกิจกรรม',
                default => 'กรุณาตรวจสอบข้อมูลการเข้าร่วมและหลักฐานให้ตรงกับเงื่อนไขกิจกรรม',
            };
        }

        return $this->suggest($actor, $useAi, $steps ? 'admin_step_review' : 'admin_activity_review',
            $context, $instructions, $checks[0], $note);
    }

    /** @return array{source:string,title:string,body:string} */
    public function activity(User $actor, string $topic, string $evidenceType, string $frequency, bool $useAi): array
    {
        $theme = self::THEMES[$evidenceType === 'step_count' ? 'walking' : $topic];
        $mode = ActivityService::MODES[$evidenceType];
        $frequency = ActivityService::FREQUENCIES[$frequency];
        $context = "กิจกรรม {$theme} · วิธีส่ง {$mode} · ความถี่ {$frequency}";

        return $this->suggest($actor, $useAi, 'admin_activity_draft', $context,
            'title เป็นชื่อกิจกรรมชวนเข้าร่วม body เป็นคำเชิญสั้น ๆ ให้สอดคล้องกับหัวข้อและวิธีส่งหลักฐาน',
            'ชวนกัน'.$theme, "มาร่วมกัน{$theme} บันทึกการเข้าร่วมด้วยวิธีที่กำหนด ({$mode}) ส่งได้{$frequency}");
    }

    /** @return array{source:string,title:string,body:string} */
    public function challenge(User $actor, string $scopeType, string $metric, bool $useAi): array
    {
        $scope = ChallengeService::SCOPES[$scopeType];
        $metric = ChallengeService::METRICS[$metric];
        $context = "ภารกิจระดับ{$scope} · ตัวชี้วัด {$metric}";

        return $this->suggest($actor, $useAi, 'admin_challenge_draft', $context,
            'title เป็นชื่อภารกิจชวนเข้าร่วม body เป็นคำเชิญสั้น ๆ ที่สอดคล้องกับขอบเขตและตัวชี้วัด',
            "ภารกิจ{$scope} · {$metric}", "ร่วมภารกิจระดับ{$scope} ติดตามผลจาก{$metric}ให้ถึงเป้าหมายภายในช่วงเวลาที่กำหนด");
    }

    /** @return array{source:string,title:string,body:string} */
    private function suggest(User $actor, bool $useAi, string $feature, string $context, string $instructions, string $title, string $body): array
    {
        $local = ['source' => 'local', 'title' => $title, 'body' => $body];
        if (! $useAi || ! $this->enabled()) {
            return $local;
        }
        // All variable context comes from allowlisted labels or server-calculated checks.
        $prompt = <<<PROMPT
ช่วยผู้ดูแลโครงการกิจกรรมสุขภาพ เขียนภาษาไทยเท่านั้น ตอบเป็น JSON {"title":"...","body":"..."}
{$instructions}
ใช้ภาษากลาง กระชับ title ไม่เกินแปดสิบตัวอักษร body ไม่เกินสองร้อยตัวอักษร
ห้ามเพิ่มกติกา ตัวเลข วันเวลา รางวัล ชื่อบุคคล ลิงก์ ขอข้อมูลส่วนตัว หรือให้คำแนะนำทางการแพทย์
บริบท {$context}
PROMPT;
        $result = $this->ai->complete($feature, $prompt, $actor, fn (string $text) => $this->parse($text) !== null);
        $draft = $result->text === null ? null : $this->parse($result->text);

        return $draft === null ? $local : ['source' => $result->status === 'cached' ? 'cached' : 'ai'] + $draft;
    }

    /** @return array{title:string,body:string}|null */
    private function parse(string $text): ?array
    {
        $text = preg_replace('/\A\x60{3}(?:json)?\s*|\s*\x60{3}\z/i', '', $text);
        $data = json_decode((string) $text, true, 4);
        if (! is_array($data) || count($data) !== 2) {
            return null;
        }
        foreach (['title' => 80, 'body' => 200] as $key => $limit) {
            $value = $data[$key] ?? null;
            if (! is_string($value) || mb_strlen($value) > $limit || ! preg_match('/[ก-ฮ]/u', $value)
                || ! preg_match('/\A[ก-๎\sA-Za-z.,!?()“”‘’·–—-]+\z/u', $value)
                || preg_match('/[\p{C}\p{N}]|[a-z]+\.[a-z]+|อนุมัติ|ปฏิเสธ|ผ่านการตรวจแล้ว|ไม่ผ่าน|ทุจริต|โกง|ปลอม|หลอกลวง|รางวัล|โบนัส|วินิจฉัย|รักษาโรค/iu', $value)) {
                return null;
            }
        }

        return ['title' => trim($data['title']), 'body' => trim($data['body'])];
    }
}
