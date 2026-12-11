<?php

namespace App\Models;

use Database\Factories\PointWalletFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'user_id',
    'available_points',
    'lifetime_earned_points',
    'redeemed_points',
    'expired_points',
    'version',
])]
class PointWallet extends Model
{
    /** @use HasFactory<PointWalletFactory> */
    use HasFactory;

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<PointTransaction, $this> */
    public function transactions(): HasMany
    {
        return $this->hasMany(PointTransaction::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'available_points' => 'integer',
            'lifetime_earned_points' => 'integer',
            'redeemed_points' => 'integer',
            'expired_points' => 'integer',
            'version' => 'integer',
        ];
    }
}
