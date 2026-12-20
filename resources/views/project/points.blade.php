<x-project-page title="ประวัติคะแนน">
    <x-project-metrics :items="['สะสมสุทธิ' => $wallet?->lifetime_earned_points ?? 0, 'แลกรางวัลแล้ว' => $wallet?->redeemed_points ?? 0, 'คงเหลือ' => $wallet?->available_points ?? 0]" />
    <section class="project-card">
        <h2>รายการ WellPoint</h2>
        @forelse($transactions as $entry)
            <div class="flex justify-between gap-3 border-t pt-3 dark:border-slate-700">
                <div>
                    <strong>{{ ['earn'=>'รับคะแนน','bonus'=>'โบนัส','adjustment'=>'ปรับคะแนน','redeem'=>'แลกรางวัล','expired'=>'หมดอายุ','reversal'=>'คืนรายการ'][$entry->type->value] }}</strong>
                    <p>{{ $entry->effective_at->timezone(config('wellpoint.display_timezone'))->format('d/m/Y H:i') }}</p>
                    @isset($entry->metadata['reason'])<p class="break-words">{{ $entry->metadata['reason'] }}</p>@endisset
                </div>
                <div class="shrink-0 text-right tabular-nums">
                    <strong @class(['text-rose-600'=>$entry->amount<0])>{{ $entry->amount>0 ? '+' : '' }}{{ number_format($entry->amount) }}</strong>
                    <p>เหลือ {{ number_format($entry->balance_after) }}</p>
                </div>
            </div>
        @empty
            <p>ยังไม่มีรายการคะแนน</p>
        @endforelse
        {{ $transactions->links() }}
    </section>
</x-project-page>
