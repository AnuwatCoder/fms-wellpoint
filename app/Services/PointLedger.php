<?php

namespace App\Services;

use App\Enums\PointTransactionType;
use App\Models\PointTransaction;
use App\Models\PointWallet;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;
use Ramsey\Uuid\Uuid;

final class PointLedger
{
    /** Caller locks the user before any dependent resources in the same transaction.
     * @param  array<string, mixed>  $metadata
     */
    public function post(int $userId, Model $source, PointTransactionType $type, int $amount, string $date, array $metadata = [], ?string $key = null): PointTransaction
    {
        if (DB::transactionLevel() === 0 || $amount === 0 || ($type !== PointTransactionType::Adjustment && ($amount < 0) !== ($type === PointTransactionType::Redeem))) {
            throw new LogicException('Invalid posting or missing wallet transaction.');
        }
        $key ??= Uuid::uuid5(Uuid::NAMESPACE_URL, "wellpoint:{$source->getMorphClass()}:{$source->getKey()}:{$type->value}")->toString();
        PointWallet::query()->firstOrCreate(['user_id' => $userId]);
        $wallet = PointWallet::query()->where('user_id', $userId)->lockForUpdate()->firstOrFail();
        $prior = PointTransaction::query()->where('idempotency_key', $key)->first();
        if ($prior) {
            if ($prior->user_id !== $userId || $prior->source_type !== $source->getMorphClass() || $prior->source_id !== $source->getKey() || $prior->amount !== $amount || $prior->type !== $type || ($prior->metadata['reason'] ?? null) !== ($metadata['reason'] ?? null)) {
                throw ValidationException::withMessages(['request_id' => 'รายการนี้ถูกใช้แล้ว กรุณาโหลดหน้าใหม่']);
            }

            return $prior;
        }
        $balance = $wallet->available_points + $amount;
        $earned = $wallet->lifetime_earned_points + ($type === PointTransactionType::Redeem ? 0 : $amount);
        if ($type === PointTransactionType::Adjustment && min($balance, $earned) < 0) {
            throw ValidationException::withMessages(['amount' => 'หักคะแนนเกินยอดที่มีอยู่ไม่ได้']);
        }
        if ($balance < 0) {
            throw ValidationException::withMessages(['reward' => 'คะแนนไม่เพียงพอสำหรับแลกรางวัลนี้']);
        }
        $wallet->update([
            'available_points' => $balance,
            'lifetime_earned_points' => $earned,
            'redeemed_points' => $wallet->redeemed_points + ($type === PointTransactionType::Redeem ? -$amount : 0),
            'version' => $wallet->version + 1,
        ]);

        return $wallet->transactions()->create([
            'user_id' => $userId, 'type' => $type, 'amount' => $amount, 'balance_after' => $balance,
            'idempotency_key' => $key, 'source_type' => $source->getMorphClass(), 'source_id' => $source->getKey(),
            'activity_date' => $date, 'effective_at' => now(), 'metadata' => $metadata,
        ]);
    }
}
