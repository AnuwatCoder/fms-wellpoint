<?php

namespace App\Models;

use Database\Factories\WalkingSessionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property string $client_session_id
 * @property string $status
 * @property Carbon $started_at
 * @property Carbon|null $ended_at
 * @property int $active_seconds
 * @property int $estimated_steps
 * @property int $distance_meters
 * @property string $estimated_calories
 * @property bool $is_estimate
 * @property array<string, int|string>|null $sensor_summary
 * @property Carbon|null $synced_at
 */
#[Fillable([
    'user_id',
    'client_session_id',
    'status',
    'started_at',
    'ended_at',
    'active_seconds',
    'estimated_steps',
    'distance_meters',
    'estimated_calories',
    'is_estimate',
    'sensor_summary',
    'synced_at',
])]
class WalkingSession extends Model
{
    /** @use HasFactory<WalkingSessionFactory> */
    use HasFactory;

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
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
            'started_at' => 'datetime',
            'ended_at' => 'datetime',
            'active_seconds' => 'integer',
            'estimated_steps' => 'integer',
            'distance_meters' => 'integer',
            'estimated_calories' => 'decimal:2',
            'is_estimate' => 'boolean',
            'sensor_summary' => 'array',
            'synced_at' => 'datetime',
        ];
    }
}
