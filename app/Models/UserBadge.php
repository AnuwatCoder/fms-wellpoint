<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['user_id', 'badge_id', 'source_type', 'source_id', 'awarded_at', 'award_data'])]
class UserBadge extends Model
{
    /** @return BelongsTo<Badge, $this> */
    public function badge(): BelongsTo
    {
        return $this->belongsTo(Badge::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['award_data' => 'array', 'awarded_at' => 'immutable_datetime'];
    }
}
