<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property CarbonImmutable $submitted_at
 * @property array{points:int,mode:string,steps?:int,recorded_by?:int} $submission_data
 */
#[Fillable(['health_activity_id', 'user_id', 'idempotency_key', 'status', 'risk_level', 'evidence_path', 'evidence_sha256', 'submission_data', 'submitted_at', 'reviewed_by', 'reviewed_at', 'review_note'])]
class ActivitySubmission extends Model
{
    /** @return BelongsTo<HealthActivity, $this> */
    public function activity(): BelongsTo
    {
        return $this->belongsTo(HealthActivity::class, 'health_activity_id');
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['submission_data' => 'array', 'submitted_at' => 'immutable_datetime', 'reviewed_at' => 'immutable_datetime'];
    }
}
