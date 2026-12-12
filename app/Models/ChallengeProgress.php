<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['challenge_participant_id', 'period_start', 'current_value', 'progress_percent', 'calculated_at'])]
class ChallengeProgress extends Model
{
    protected $table = 'challenge_progress';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['calculated_at' => 'immutable_datetime', 'progress_percent' => 'float'];
    }
}
