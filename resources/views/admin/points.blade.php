<x-project-page title="จัดการคะแนน" admin>
    @if($selected)
        <form class="project-card" action="{{ route('admin.points.adjust',$selected) }}" method="post">
            @csrf
            <input type="hidden" name="request_id" value="{{ Str::uuid() }}">
            <h2>{{ $selected->name }} · คงเหลือ {{ number_format($selected->pointWallet?->available_points ?? 0) }} คะแนน</h2>
            <p>{{ $selected->email }}</p>
            <label>จำนวนคะแนน เช่น 10 เพื่อเพิ่ม หรือ -10 เพื่อหัก
                <input name="amount" type="number" required min="-1000000" max="1000000" value="{{ old('amount') }}">
            </label>
            <label>เหตุผลที่ผู้เข้าร่วมจะเห็น<input name="reason" required minlength="3" maxlength="500" value="{{ old('reason') }}"></label>
            <div class="flex items-center gap-4"><button class="project-button">ยืนยันปรับคะแนน</button><a class="project-link" href="{{ route('admin.points') }}">ยกเลิก</a></div>
        </form>
        <section class="project-card">
            <h2>ประวัติคะแนนของ {{ $selected->name }}</h2>
            @forelse($history as $entry)
                <div class="border-t pt-3 dark:border-slate-700">
                    <strong>{{ $entry->amount > 0 ? '+' : '' }}{{ number_format($entry->amount) }} · คงเหลือ {{ number_format($entry->balance_after) }}</strong>
                    <p>{{ $entry->effective_at->timezone(config('wellpoint.display_timezone'))->format('d/m/Y H:i') }} · {{ $entry->metadata['reason'] ?? $entry->type->value }}</p>
                </div>
            @empty
                <p>ยังไม่มีรายการ</p>
            @endforelse
            {{ $history->links() }}
        </section>
    @endif
    <section class="project-card">
        <form class="flex flex-wrap items-end gap-2">
            <label class="grow">ชื่อ อีเมล หรือรหัสบุคลากร<input type="search" name="q" value="{{ $search }}" maxlength="120"></label>
            <button class="project-button">ค้นหา</button>
        </form>
        @forelse($members as $member)
            <div class="flex flex-wrap items-center justify-between gap-2 border-t pt-3 dark:border-slate-700">
                <div><strong>{{ $member->name }}</strong><p>{{ $member->department?->name ?? 'ไม่ระบุหน่วยงาน' }} · {{ $member->email }}</p></div>
                <a class="project-link" href="{{ route('admin.points',['member'=>$member,'q'=>$search,'page'=>$members->currentPage()]) }}">{{ number_format($member->pointWallet?->available_points ?? 0) }} คะแนน · ดูและปรับ</a>
            </div>
        @empty
            <p>ไม่พบผู้เข้าร่วมที่อนุมัติแล้ว</p>
        @endforelse
        {{ $members->links() }}
    </section>
</x-project-page>
