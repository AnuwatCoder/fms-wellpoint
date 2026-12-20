<x-project-page title="คำขอข้อมูลส่วนบุคคล" admin>
    <section class="project-card">
        <h2>คำขอลบข้อมูล</h2>
        <p>ดำเนินการตามขั้นตอนตรวจสอบขององค์กรก่อน แล้วใช้เลขอ้างอิงที่ไม่มีข้อมูลส่วนบุคคลเพื่อปิดคำขอ การบันทึกเลขอ้างอิงจะไม่ลบบัญชีอัตโนมัติ</p>
        @forelse($items as $item)
            <div class="border-t pt-3 dark:border-slate-700">
                <strong>#{{ $item->id }} · {{ $item->name ?? 'บัญชีถูกลบแล้ว' }}</strong>
                <p>ส่งเมื่อ {{ now()->parse($item->created_at)->timezone(config('wellpoint.display_timezone'))->format('d/m/Y H:i') }}</p>
                @if($item->resolved_at)
                    <span class="project-tag">ปิดคำขอแล้ว · {{ $item->reference }}</span>
                @else
                    <form class="mt-3 flex flex-wrap items-end gap-2" method="post" action="{{ route('admin.privacy.resolve',$item->id) }}">
                        @csrf
                        <label>เลขอ้างอิงการตรวจสอบ<input name="reference" required maxlength="80" pattern="[A-Za-z0-9_\-]+"></label>
                        <button class="project-button">บันทึกผลและปิดคำขอ</button>
                    </form>
                @endif
            </div>
        @empty
            <p>ยังไม่มีคำขอ</p>
        @endforelse
        {{ $items->links() }}
    </section>
</x-project-page>
