<?php

namespace App\Services;

use App\Enums\PointTransactionType;
use App\Models\Reward;
use App\Models\RewardRedemption;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Ramsey\Uuid\Uuid;

final class RewardService
{
    public function __construct(private PointLedger $ledger, private ProjectNotice $notice) {}

    public function redeem(User $member, int $rewardId, string $requestId, int $expectedCost): RewardRedemption
    {
        Gate::forUser($member)->authorize('rewards.redeem');

        return DB::transaction(function () use ($member, $rewardId, $requestId, $expectedCost) {
            User::query()->lockForUpdate()->findOrFail($member->id);
            $key = Uuid::uuid5(Uuid::NAMESPACE_URL, "redeem:{$member->id}:{$requestId}")->toString();
            $existing = RewardRedemption::query()->where('idempotency_key', $key)->first();
            if ($existing) {
                abort_if($existing->reward_id !== $rewardId, 409);

                return $existing;
            }
            $reward = Reward::query()->lockForUpdate()->findOrFail($rewardId);
            if (! $reward->is_active || $reward->stock_quantity < 1 || $reward->available_from?->isFuture() || $reward->available_until?->isPast()) {
                throw ValidationException::withMessages(['reward' => 'รางวัลนี้หมดหรืออยู่นอกช่วงเวลาแลก']);
            }
            if ($reward->points_cost !== $expectedCost || $expectedCost < 1) {
                throw ValidationException::withMessages(['reward' => 'คะแนนที่ใช้แลกเปลี่ยนแปลง กรุณาตรวจสอบอีกครั้ง']);
            }
            $redemption = RewardRedemption::query()->create([
                'user_id' => $member->id, 'reward_id' => $rewardId, 'redemption_code' => (string) Str::uuid(),
                'idempotency_key' => $key, 'points_spent' => $reward->points_cost, 'redeemed_at' => now(), 'status' => 'approved',
            ]);
            $entry = $this->ledger->post($member->id, $redemption, PointTransactionType::Redeem, -$reward->points_cost,
                now(config('wellpoint.display_timezone'))->toDateString());
            $redemption->update(['point_transaction_id' => $entry->id, 'qr_token_hash' => hash('sha256', ProjectQr::pickup($redemption))]);
            $reward->decrement('stock_quantity');
            ProjectAudit::record($member, $redemption, 'reward.redeemed', ['points' => $reward->points_cost]);
            $this->notice->send($member->id, 'rewards', "แลก {$reward->name} สำเร็จ แสดง QR ที่จุดรับของ");

            return $redemption;
        }, 3);
    }

    public function collect(User $operator, string $code): void
    {
        Gate::forUser($operator)->authorize('rewards.manage');
        DB::transaction(function () use ($operator, $code): void {
            $item = RewardRedemption::query()->where('qr_token_hash', hash('sha256', strtoupper($code)))->lockForUpdate()->first();
            if (! $item || $item->status !== 'approved' || $item->expires_at?->isPast()) {
                throw ValidationException::withMessages(['code' => 'รหัสไม่ถูกต้อง หมดอายุ หรือรับของไปแล้ว']);
            }
            abort_if($item->user_id === $operator->id, 403);
            $item->update(['status' => 'collected', 'collected_at' => now(), 'processed_by' => $operator->id, 'qr_token_hash' => null]);
            ProjectAudit::record($operator, $item, 'reward.collected');
            $this->notice->send($item->user_id, 'rewards', 'ยืนยันการรับรางวัลเรียบร้อยแล้ว');
        }, 3);
    }
}
