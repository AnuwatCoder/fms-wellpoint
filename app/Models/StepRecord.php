<?php

namespace App\Models;

use Database\Factories\StepRecordFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Carbon;

/**
 * @property Carbon $activity_date
 * @property int $total_steps
 * @property int $verified_steps
 * @property array{evidence_ids?: list<int>}|null $source_summary
 */
#[Fillable([
    'user_id',
    'activity_date',
    'total_steps',
    'verified_steps',
    'source_strategy',
    'source_summary',
    'verified_at',
])]
class StepRecord extends Model
{
    /** @use HasFactory<StepRecordFactory> */
    use HasFactory;

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return MorphMany<PointTransaction, $this> */
    public function pointTransactions(): MorphMany
    {
        return $this->morphMany(PointTransaction::class, 'source');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'activity_date' => 'date',
            'total_steps' => 'integer',
            'verified_steps' => 'integer',
            'source_summary' => 'array',
            'verified_at' => 'datetime',
        ];
    }
}
