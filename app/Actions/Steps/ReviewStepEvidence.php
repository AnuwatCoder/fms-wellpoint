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

    public function approve(User $reviewer, StepEvidence $evidence, ?string $note = null): StepEvidence
    {
        return DB::transaction(function () use ($reviewer, $evidence, $note): StepEvidence {
            $lockedEvidence = StepEvidence::query()->lockForUpdate()->findOrFail($evidence->id);
            abort_unless($reviewer->can('evidences.review') && $lockedEvidence->user_id !== $reviewer->id, 403);

            if ($lockedEvidence->status === StepEvidenceStatus::Approved) {
                return $lockedEvidence;
            }

            $this->ensurePending($lockedEvidence);

            $lockedEvidence->update([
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
            $this->writeAuditLog($reviewer, $lockedEvidence, StepEvidenceStatus::Approved, $note);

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

    private function writeAuditLog(User $reviewer, StepEvidence $evidence, StepEvidenceStatus $status, ?string $note): void
    {
        AuditLog::query()->create([
            'user_id' => $reviewer->id,
            'auditable_type' => $evidence->getMorphClass(),
            'auditable_id' => $evidence->id,
            'event' => 'step_evidence.'.$status->value,
            'old_values' => ['status' => StepEvidenceStatus::Pending->value],
            'new_values' => ['status' => $status->value, 'has_note' => filled($note)],
            'ip_address' => request()->ip(),
            'user_agent' => Str::limit((string) request()->userAgent(), 1000, ''),
            'request_id' => request()->attributes->get('wellpoint_request_id') ?? Str::uuid(),
        ]);
    }
}
