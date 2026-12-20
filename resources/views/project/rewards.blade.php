<x-project-page title="แลกรางวัล">
    <div class="health-card">
        <div class="health-heading text-amber-700 dark:text-amber-300"><flux:icon.gift /> คะแนนที่ใช้ได้</div>
        <div class="mt-2 text-4xl font-bold tabular-nums">{{ number_format($balance) }} <span class="text-base font-medium text-slate-500 dark:text-slate-400">WellPoint</span></div>
    </div>
    @can('rewards.manage')
        <x-admin-shortcut :href="route('project.admin', 'rewards')">จัดการรางวัลและส่งมอบ</x-admin-shortcut>
    @endcan
    <div class="grid gap-4 md:grid-cols-2">
        @forelse($rewards as $reward)
            <article class="project-card">
                <span class="project-tag">คงเหลือ {{ number_format($reward->stock_quantity) }} ชิ้น</span>
                <h3>{{ $reward->name }}</h3>
                @if($reward->description)<p>{{ $reward->description }}</p>@endif
                <strong>{{ number_format($reward->points_cost) }} WellPoint</strong>
                @can('rewards.redeem')
                    <form method="post" action="{{ route('rewards.redeem',$reward) }}" x-on:submit="if (!confirm('ยืนยันใช้ {{ $reward->points_cost }} WellPoint แลกรางวัลนี้หรือไม่')) $event.preventDefault()" x-data>
                        @csrf
                        <input type="hidden" name="request_id" value="{{ Str::uuid() }}">
                        <input type="hidden" name="points_cost" value="{{ $reward->points_cost }}">
                        <button class="project-button w-full" @disabled(!$reward->stock_quantity || $reward->points_cost>$balance)>
                            {{ !$reward->stock_quantity?'ของหมด':($reward->points_cost>$balance?'คะแนนไม่พอ':'แลกรางวัล') }}
                        </button>
                    </form>
                @endcan
            </article>
        @empty
            <div class="project-card md:col-span-2"><p>ยังไม่มีรางวัลในช่วงนี้</p></div>
        @endforelse
    </div>
    {{ $rewards->links() }}
    <section class="project-card scroll-mt-20" id="reward-history">
        <h2>ประวัติการแลก</h2>
        @forelse($redemptions as $entry)
            <div class="border-t border-slate-200 pt-4 dark:border-slate-700">
                <strong>{{ $entry->reward->name }} · −{{ number_format($entry->points_spent) }} WellPoint</strong>
                <p>เลขที่ {{ strtoupper(substr($entry->redemption_code,0,8)) }} · {{ $entry->redeemed_at->setTimezone(config('wellpoint.display_timezone'))->format('d/m/Y H:i') }}</p>
                @if($entry->status==='approved' && !$entry->expires_at?->isPast())
                    <x-project-qr :code="\App\Services\ProjectQr::pickup($entry)" label="แสดง QR ที่จุดรับของ" />
                @else
                    <span class="project-tag">{{ $entry->status==='collected'?'รับแล้ว':'ไม่สามารถรับของได้' }}</span>
                @endif
            </div>
        @empty
            <p>ยังไม่มีรายการแลก</p>
        @endforelse
        {{ $redemptions->links() }}
    </section>
</x-project-page>
