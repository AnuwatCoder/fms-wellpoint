<?php

namespace Database\Seeders\Demo;

use App\Actions\Steps\ReviewStepEvidence;
use App\Actions\Steps\StoreWalkingSession;
use App\Actions\Steps\SubmitStepEvidence;
use App\Models\StepEvidence;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

final class WalkingData
{
    /** @var list<string> */
    public array $files = [];

    public function __construct(
        private SubmitStepEvidence $submit,
        private ReviewStepEvidence $review,
        private StoreWalkingSession $sessions,
    ) {}

    /** @param array<string, User> $users */
    public function seed(array $users, CarbonImmutable $today): void
    {
        $member = $users['staff'];
        $admin = $users['admin'];
        CarbonImmutable::withTestNow($today->subDays(100)->addHours(10)->utc(), function () use ($member, $admin): void {
            $this->review->reject($admin, $this->evidence($member, 1111), 'ภาพเก่าสำหรับทดสอบอายุการเก็บข้อมูล');
        });

        foreach (['staff' => 30, 'team' => 7, 'finance' => 5, 'it' => 4, 'private' => 2] as $key => $days) {
            $user = $users[$key];
            for ($ago = $days - 1; $ago >= 0; $ago--) {
                $at = $ago === 0 ? CarbonImmutable::now() : $today->subDays($ago)->addHours(18)->utc();
                CarbonImmutable::withTestNow($at, function () use ($user, $admin, $ago, $key): void {
                    $steps = $ago === 0 ? 8200 + $user->id % 100 : 2200 + (($ago * 3127 + $user->id * 211) % 9900);
                    if ($ago === 1 && $key === 'staff') {
                        $this->review->approve($admin, $this->evidence($user, 3600));
                        $steps = 10420;
                    }
                    $this->review->approve($admin, $this->evidence($user, $steps));
                    if ($ago <= 2) {
                        $this->walk($user, 1650 + $ago * 80);
                    }
                });
            }
        }

        $this->review->reject($admin, $this->evidence($member, 9500, 4500), 'จำนวนก้าวไม่ตรงกับภาพ กรุณาส่งหลักฐานใหม่');
        $high = $this->evidence($member, 12800, 5800);
        DB::table('fraud_alerts')->insert([
            'user_id' => $member->id, 'subject_type' => $high->getMorphClass(), 'subject_id' => $high->id,
            'alert_type' => 'ocr_mismatch', 'risk_level' => $high->risk_level->value, 'risk_score' => $high->risk_score,
            'details' => json_encode(['source' => 'demo', 'ocr_steps' => 5800], JSON_THROW_ON_ERROR),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        foreach (['team' => 'medium', 'finance' => 'low'] as $key => $risk) {
            $pending = $this->evidence($users[$key], 10850);
            // Simulate different image-review scores for the risk filters.
            $pending->update(['risk_level' => $risk, 'risk_score' => $risk === 'medium' ? 35 : 10]);
        }
    }

    private function walk(User $user, int $steps): void
    {
        $this->sessions->handle($user, [
            'client_session_id' => (string) Str::uuid(), 'started_at' => now()->subMinutes(20)->toDateTimeString(),
            'ended_at' => now()->toDateTimeString(), 'active_seconds' => 1200, 'estimated_steps' => $steps,
            'sensor_summary' => [
                'algorithm_version' => '1.0.0', 'sample_count' => 60000, 'detected_peaks' => $steps,
                'permission_state' => 'granted', 'automatically_paused_count' => 0,
            ],
        ]);
    }

    private function evidence(User $user, int $steps, ?int $ocr = null): StepEvidence
    {
        $date = now(config('wellpoint.display_timezone'))->toDateString();
        $photo = self::image($user, $date, ($ocr ?? $steps).' STEPS');
        $row = $this->submit->handle($user, $photo, [
            'provider' => ['apple_health', 'google_fit', 'garmin', 'samsung_health', 'fitbit', 'other'][count($this->files) % 6],
            'evidence_date' => $date, 'confirmed_steps' => $steps, 'ocr_date' => $date,
            'ocr_steps' => $ocr ?? $steps, 'ocr_confidence' => $ocr === null ? 0.98 : 0.45,
        ]);
        $this->files[] = $row->file_path;

        return $row;
    }

    public static function image(User $user, string $date, string $caption): UploadedFile
    {
        $image = imagecreatetruecolor(420, 340);
        if (! $image) {
            throw new RuntimeException('Cannot create a sample image.');
        }
        $white = 0xFFFFFF;
        $teal = 0x0F766E;
        $navy = 0x0F172A;
        imagefill($image, 0, 0, $white);
        imagefilledrectangle($image, 0, 0, 420, 70, $teal);
        imagestring($image, 5, 24, 26, 'FMS WELLPOINT  /  DEMO', $white);
        imagestring($image, 5, 24, 98, $date, $navy);
        imagestring($image, 5, 24, 144, $caption, $teal);
        imagestring($image, 4, 24, 214, (string) $user->employee_no, $navy);
        imagestring($image, 3, 24, 295, 'SYNTHETIC DATA - FOR TESTING ONLY', $navy);
        ob_start();
        imagepng($image);
        $content = ob_get_clean();
        if (! $content) {
            throw new RuntimeException('Cannot encode a sample image.');
        }

        return UploadedFile::fake()->createWithContent('demo.png', $content);
    }
}
