<?php

namespace App\Actions\Steps;

use App\Enums\RiskLevel;
use App\Enums\StepEvidenceStatus;
use App\Models\AuditLog;
use App\Models\StepEvidence;
use App\Models\User;
use App\Services\PerceptualImageHasher;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class SubmitStepEvidence
{
    public function __construct(private PerceptualImageHasher $perceptualImageHasher) {}

    /**
     * @param  array{
     *     provider: string,
     *     evidence_date: string,
     *     confirmed_steps: int,
     *     ocr_steps: int|null,
     *     ocr_date: string|null,
     *     ocr_confidence: float|null,
     *     ocr_text: string|null
     * }  $data
     */
    public function handle(User $user, UploadedFile $photo, array $data): StepEvidence
    {
        $path = $photo->getPathname();
        $sha256 = hash_file('sha256', $path);

        if ($sha256 === false) {
            throw new RuntimeException('Unable to hash the uploaded evidence.');
        }

        if (StepEvidence::withTrashed()->where('file_sha256', $sha256)->exists()) {
            throw ValidationException::withMessages([
                'photo' => __('ภาพหลักฐานนี้เคยถูกส่งเข้าสู่ระบบแล้ว'),
            ]);
        }

        $imageSize = getimagesize($path);

        if ($imageSize === false) {
            throw ValidationException::withMessages([
                'photo' => __('ไม่สามารถอ่านข้อมูลรูปภาพได้'),
            ]);
        }

        $perceptualHash = $this->perceptualImageHasher->hash($path);
        $riskScore = $this->calculateRiskScore($user, $perceptualHash, $data);
        $riskLevel = match (true) {
            $riskScore >= 50 => RiskLevel::High,
            $riskScore >= 25 => RiskLevel::Medium,
            default => RiskLevel::Low,
        };

        $extension = strtolower($photo->guessExtension() ?: $photo->extension() ?: 'jpg');
        $storedPath = $photo->storeAs(
            'step-evidences/'.$user->id.'/'.CarbonImmutable::parse($data['evidence_date'])->format('Y-m'),
            Str::uuid().'.'.$extension,
            'local',
        );

        if ($storedPath === false) {
            throw new RuntimeException('Unable to store the uploaded evidence.');
        }

        try {
            return DB::transaction(function () use ($user, $photo, $data, $sha256, $perceptualHash, $riskScore, $riskLevel, $storedPath, $imageSize): StepEvidence {
                $evidence = StepEvidence::query()->create([
                    'user_id' => $user->id,
                    'provider' => $data['provider'],
                    'evidence_date' => $data['evidence_date'],
                    'file_path' => $storedPath,
                    'original_name' => Str::limit(basename($photo->getClientOriginalName()), 255, ''),
                    'mime_type' => $photo->getMimeType(),
                    'file_size' => $photo->getSize(),
                    'image_width' => $imageSize[0],
                    'image_height' => $imageSize[1],
                    'file_sha256' => $sha256,
                    'perceptual_hash' => $perceptualHash,
                    'ocr_steps' => $data['ocr_steps'],
                    'ocr_date' => $data['ocr_date'],
                    'ocr_confidence' => $data['ocr_confidence'],
                    'ocr_payload' => [
                        'text' => Str::limit(strip_tags((string) $data['ocr_text']), 10000, ''),
                        'processed_in_browser' => true,
                    ],
                    'confirmed_steps' => $data['confirmed_steps'],
                    'status' => StepEvidenceStatus::Pending,
                    'risk_level' => $riskLevel,
                    'risk_score' => $riskScore,
                ]);

                AuditLog::query()->create([
                    'user_id' => $user->id,
                    'auditable_type' => $evidence->getMorphClass(),
                    'auditable_id' => $evidence->id,
                    'event' => 'step_evidence.submitted',
                    'new_values' => [
                        'status' => StepEvidenceStatus::Pending->value,
                        'risk_level' => $riskLevel->value,
                    ],
                    'ip_address' => request()->ip(),
                    'user_agent' => Str::limit((string) request()->userAgent(), 1000, ''),
                    'request_id' => Str::uuid(),
                ]);

                return $evidence;
            });
        } catch (Throwable $exception) {
            Storage::disk('local')->delete($storedPath);

            if ($exception instanceof QueryException && in_array((string) $exception->getCode(), ['23000', '23505'], true)) {
                throw ValidationException::withMessages([
                    'photo' => __('ภาพหลักฐานนี้เคยถูกส่งเข้าสู่ระบบแล้ว'),
                ]);
            }

            throw $exception;
        }
    }

    /**
     * @param  array{evidence_date: string, confirmed_steps: int, ocr_steps: int|null, ocr_date: string|null, ocr_confidence: float|null}  $data
     */
    private function calculateRiskScore(User $user, ?string $perceptualHash, array $data): float
    {
        $score = 0.0;

        if ($perceptualHash !== null) {
            $hasSimilarImage = StepEvidence::withTrashed()
                ->whereNotNull('perceptual_hash')
                ->latest('id')
                ->limit(500)
                ->pluck('perceptual_hash')
                ->contains(function (mixed $existingHash) use ($perceptualHash): bool {
                    if (! is_string($existingHash)) {
                        return false;
                    }

                    $distance = $this->perceptualImageHasher->distance($perceptualHash, $existingHash);

                    return $distance !== null && $distance <= 5;
                });

            if ($hasSimilarImage) {
                $score += 50;
            }
        }

        if ($data['ocr_confidence'] !== null && $data['ocr_confidence'] < 0.65) {
            $score += 20;
        }

        if ($data['ocr_date'] !== null && $data['ocr_date'] !== $data['evidence_date']) {
            $score += 30;
        }

        if ($data['ocr_steps'] !== null && $data['ocr_steps'] > 0) {
            $difference = abs($data['confirmed_steps'] - $data['ocr_steps']) / $data['ocr_steps'];

            if ($difference > 0.15) {
                $score += 20;
            }
        }

        if (StepEvidence::query()->whereBelongsTo($user)->whereDate('evidence_date', $data['evidence_date'])->exists()) {
            $score += 10;
        }

        return min($score, 100);
    }
}
