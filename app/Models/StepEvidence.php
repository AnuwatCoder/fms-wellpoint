<?php

namespace App\Models;

use App\Enums\RiskLevel;
use App\Enums\StepEvidenceStatus;
use Database\Factories\StepEvidenceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property Carbon $evidence_date
 * @property Carbon|null $ocr_date
 * @property StepEvidenceStatus $status
 * @property RiskLevel $risk_level
 */
#[Fillable([
    'user_id',
    'reviewed_by',
    'provider',
    'evidence_date',
    'file_path',
    'original_name',
    'mime_type',
    'file_size',
    'image_width',
    'image_height',
    'file_sha256',
    'perceptual_hash',
    'ocr_steps',
    'ocr_date',
    'ocr_confidence',
    'ocr_payload',
    'confirmed_steps',
    'status',
    'risk_level',
    'risk_score',
    'review_note',
    'reviewed_at',
])]
class StepEvidence extends Model
{
    /** @use HasFactory<StepEvidenceFactory> */
    use HasFactory, SoftDeletes;

    public const OCR_CONFIDENCE_THRESHOLD = 0.65;

    /** @var string */
    protected $table = 'step_evidences';

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<User, $this> */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /** @return MorphMany<AuditLog, $this> */
    public function auditLogs(): MorphMany
    {
        return $this->morphMany(AuditLog::class, 'auditable');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'evidence_date' => 'date',
            'file_size' => 'integer',
            'image_width' => 'integer',
            'image_height' => 'integer',
            'ocr_steps' => 'integer',
            'ocr_date' => 'date',
            'ocr_confidence' => 'decimal:4',
            'ocr_payload' => 'array',
            'confirmed_steps' => 'integer',
            'status' => StepEvidenceStatus::class,
            'risk_level' => RiskLevel::class,
            'risk_score' => 'decimal:2',
            'reviewed_at' => 'datetime',
        ];
    }
}
