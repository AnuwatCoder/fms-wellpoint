<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property CarbonImmutable|null $expires_at
 */
#[Fillable(['user_id', 'reward_id', 'redemption_code', 'idempotency_key', 'point_transaction_id', 'points_spent', 'status', 'qr_token_hash', 'redeemed_at', 'collected_at', 'processed_by'])]
class RewardRedemption extends Model
{
    /** @return BelongsTo<Reward, $this> */
    public function reward(): BelongsTo
    {
        return $this->belongsTo(Reward::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['redeemed_at' => 'immutable_datetime', 'collected_at' => 'immutable_datetime', 'expires_at' => 'immutable_datetime'];
    }
}
