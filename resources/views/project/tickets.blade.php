<x-project-page :title="$admin ? 'จัดการคำร้อง' : 'แจ้งปัญหา'" :admin="$admin">
    @unless($admin)
        <form class="project-card" action="{{ route('tickets.submit') }}" method="post">
            @csrf
            <label>หัวข้อปัญหา<input name="subject" required maxlength="150" value="{{ old('subject') }}"></label>
            <label>รายละเอียด<textarea name="body" required rows="4" maxlength="3000">{{ old('body') }}</textarea></label>
            <p>ระบุหน้าที่พบปัญหาและเวลาที่เกิดเหตุ หลีกเลี่ยงการส่งรหัสผ่านหรือข้อมูลสุขภาพส่วนตัว</p>
            <button class="project-button">ส่งคำร้อง</button>
        </form>
    @endunless
    @forelse($items as $item)
        <article class="project-card">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2>#{{ $item->id }} · {{ $item->subject }}</h2><span class="project-tag">{{ $statuses[$item->status] }}</span>
            </div>
            <p>{{ $admin ? $item->name.' · ' : '' }}{{ now()->parse($item->created_at)->timezone(config('wellpoint.display_timezone'))->format('d/m/Y H:i') }}</p>
            <div class="break-words whitespace-pre-line">{{ $item->body }}</div>
            @if($item->reply)
                <div class="rounded-xl bg-brand-50 p-3 dark:bg-brand-950">
                    <strong>คำตอบล่าสุดจากผู้ดูแล</strong>
                    <p class="break-words whitespace-pre-line">{{ $item->reply }}</p>
                </div>
            @endif
            @if($admin && $item->status !== 'resolved')
                <form class="grid gap-3" method="post" action="{{ route('admin.tickets.respond',$item->id) }}">
                    @csrf
                    <label>คำตอบล่าสุด<textarea name="reply" required maxlength="3000">{{ $item->reply }}</textarea></label>
                    <label>สถานะ<select name="status"><option value="reviewing">กำลังดำเนินการ</option><option value="resolved">ปิดคำร้อง</option></select></label>
                    <button class="project-button">ส่งคำตอบ</button>
                </form>
            @endif
        </article>
    @empty
        <div class="project-card"><p>ยังไม่มีคำร้อง</p></div>
    @endforelse
    {{ $items->links() }}
</x-project-page>
