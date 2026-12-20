<?php

namespace App\Models;

use App\Enums\PointTransactionType;
use Database\Factories\PointTransactionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * @property PointTransactionType $type
 * @property array<string, mixed>|null $metadata
 */
#[Fillable([
    'point_wallet_id',
    'user_id',
    'reversed_transaction_id',
    'type',
    'amount',
    'balance_after',
    'idempotency_key',
    'source_type',
    'source_id',
    'activity_date',
    'effective_at',
    'metadata',
])]
class PointTransaction extends Model
{
    /** @use HasFactory<PointTransactionFactory> */
    use HasFactory;

    /** @return BelongsTo<PointWallet, $this> */
    public function wallet(): BelongsTo
    {
        return $this->belongsTo(PointWallet::class, 'point_wallet_id');
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<PointTransaction, $this> */
    public function reversedTransaction(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reversed_transaction_id');
    }

    /** @return MorphTo<Model, $this> */
    public function source(): MorphTo
    {
        return $this->morphTo();
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'balance_after' => 'integer',
            'type' => PointTransactionType::class,
            'activity_date' => 'date',
            'effective_at' => 'datetime',
            'metadata' => 'array',
        ];
    }
}
