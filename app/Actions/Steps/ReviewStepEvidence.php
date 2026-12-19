<?php

namespace App\Actions\Steps;

use App\Actions\Points\RecalculateDailyWellPoints;
use App\Enums\StepEvidenceStatus;
use App\Models\AuditLog;
use App\Models\StepEvidence;
use App\Models\StepRecord;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ReviewStepEvidence
{
    public function __construct(private RecalculateDailyWellPoints $recalculateDailyWellPoints) {}

    public function approve(User $reviewer, StepEvidence $evidence, ?string $note = null, ?int $approvedSteps = null): StepEvidence
    {
        return DB::transaction(function () use ($reviewer, $evidence, $note, $approvedSteps): StepEvidence {
            $lockedEvidence = StepEvidence::query()->lockForUpdate()->findOrFail($evidence->id);
            abort_unless($reviewer->can('evidences.review') && $lockedEvidence->user_id !== $reviewer->id, 403);

            $originalSteps = $lockedEvidence->confirmed_steps;
            $approvedSteps ??= $originalSteps;

            if ($lockedEvidence->status === StepEvidenceStatus::Approved && $approvedSteps === $originalSteps) {
                return $lockedEvidence;
            }

            $this->ensurePending($lockedEvidence);

            if ($approvedSteps < 0 || $approvedSteps > config('wellpoint.evidence.max_steps')) {
                throw ValidationException::withMessages([
                    "approvedSteps.{$lockedEvidence->id}" => 'จำนวนก้าวอยู่นอกช่วงที่กำหนด',
                ]);
            }

            $lockedEvidence->update([
                'confirmed_steps' => $approvedSteps,
                'status' => StepEvidenceStatus::Approved,
                'reviewed_by' => $reviewer->id,
                'review_note' => $note,
                'reviewed_at' => now(),
            ]);

            User::query()->whereKey($lockedEvidence->user_id)->lockForUpdate()->firstOrFail();

            StepRecord::query()->firstOrCreate(
                [
                    'user_id' => $lockedEvidence->user_id,
                    'activity_date' => $lockedEvidence->evidence_date,
                ],
                [
                    'total_steps' => 0,
                    'verified_steps' => 0,
                    'source_strategy' => 'maximum_verified',
                    'source_summary' => ['evidence_ids' => []],
                ],
            );

            $stepRecord = StepRecord::query()
                ->where('user_id', $lockedEvidence->user_id)
                ->whereDate('activity_date', $lockedEvidence->evidence_date)
                ->lockForUpdate()
                ->firstOrFail();

            $evidenceIds = collect($stepRecord->source_summary['evidence_ids'] ?? [])
                ->push($lockedEvidence->id)
                ->unique()
                ->values()
                ->all();

            $stepRecord->update([
                'total_steps' => max($stepRecord->total_steps, $lockedEvidence->confirmed_steps),
                'verified_steps' => max($stepRecord->verified_steps, $lockedEvidence->confirmed_steps),
                'source_strategy' => 'maximum_verified',
                'source_summary' => ['evidence_ids' => $evidenceIds],
                'verified_at' => now(),
            ]);

            $this->recalculateDailyWellPoints->handle($stepRecord->refresh());
            $this->writeAuditLog($reviewer, $lockedEvidence, StepEvidenceStatus::Approved, $note, $originalSteps);

            return $lockedEvidence->refresh();
        }, attempts: 3);
    }

    public function reject(User $reviewer, StepEvidence $evidence, string $note): StepEvidence
    {
        return DB::transaction(function () use ($reviewer, $evidence, $note): StepEvidence {
            $lockedEvidence = StepEvidence::query()->lockForUpdate()->findOrFail($evidence->id);
            abort_unless($reviewer->can('evidences.review') && $lockedEvidence->user_id !== $reviewer->id, 403);

            if ($lockedEvidence->status === StepEvidenceStatus::Rejected) {
                return $lockedEvidence;
            }

            $this->ensurePending($lockedEvidence);

            $lockedEvidence->update([
                'status' => StepEvidenceStatus::Rejected,
                'reviewed_by' => $reviewer->id,
                'review_note' => $note,
                'reviewed_at' => now(),
            ]);

            $this->writeAuditLog($reviewer, $lockedEvidence, StepEvidenceStatus::Rejected, $note);

            return $lockedEvidence->refresh();
        }, attempts: 3);
    }

    private function ensurePending(StepEvidence $evidence): void
    {
        if ($evidence->status !== StepEvidenceStatus::Pending) {
            throw ValidationException::withMessages([
                'review' => __('หลักฐานนี้ได้รับการตรวจสอบไปแล้ว'),
            ]);
        }
    }

    private function writeAuditLog(User $reviewer, StepEvidence $evidence, StepEvidenceStatus $status, ?string $note, ?int $originalSteps = null): void
    {
        $oldValues = ['status' => StepEvidenceStatus::Pending->value];
        $newValues = ['status' => $status->value, 'has_note' => filled($note)];

        if ($originalSteps !== null && $originalSteps !== $evidence->confirmed_steps) {
            $oldValues['confirmed_steps'] = $originalSteps;
            $newValues['confirmed_steps'] = $evidence->confirmed_steps;
        }

        AuditLog::query()->create([
            'user_id' => $reviewer->id,
            'auditable_type' => $evidence->getMorphClass(),
            'auditable_id' => $evidence->id,
            'event' => 'step_evidence.'.$status->value,
            'old_values' => $oldValues,
            'new_values' => $newValues,
            'ip_address' => request()->ip(),
            'user_agent' => Str::limit((string) request()->userAgent(), 1000, ''),
            'request_id' => request()->attributes->get('wellpoint_request_id') ?? Str::uuid(),
        ]);
    }
}
