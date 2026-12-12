<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['user_id', 'challenge_id', 'department_id', 'team_name', 'status', 'joined_at', 'completed_at'])]
class ChallengeParticipant extends Model
{
    /** @return BelongsTo<Challenge, $this> */
    public function challenge(): BelongsTo
    {
        return $this->belongsTo(Challenge::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['joined_at' => 'immutable_datetime', 'completed_at' => 'immutable_datetime'];
    }
}
