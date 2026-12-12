<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property CarbonImmutable|null $starts_at
 * @property CarbonImmutable|null $ends_at
 * @property array{minimum_steps?:int}|null $configuration
 */
#[Fillable(['activity_category_id', 'slug', 'name', 'description', 'points', 'maximum_points', 'frequency', 'evidence_type', 'approval_mode', 'status', 'starts_at', 'ends_at', 'configuration'])]
class HealthActivity extends Model
{
    use SoftDeletes;

    /** @return BelongsTo<ActivityCategory, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(ActivityCategory::class, 'activity_category_id');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['starts_at' => 'immutable_datetime', 'ends_at' => 'immutable_datetime', 'configuration' => 'array'];
    }
}
