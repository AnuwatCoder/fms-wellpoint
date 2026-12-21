<x-project-page title="ความเป็นส่วนตัว">
    <section class="project-card">
        <h2>ประกาศความเป็นส่วนตัวฉบับเต็ม</h2>
        <p>ตรวจสอบข้อมูลที่ระบบเก็บ วัตถุประสงค์ ผู้รับข้อมูล ระยะเวลาเก็บ สิทธิ และช่องทางติดต่อ DPO ได้ตลอดเวลา</p>
        <a href="{{ route('privacy.notice') }}" class="project-link w-fit"><flux:icon.document-text class="size-4.5" />อ่านประกาศความเป็นส่วนตัว</a>
    </section>
    @can('leaderboard.view')
        <form class="project-card" method="post" action="{{ route('privacy.consent') }}">
            @csrf
            <h2>การแสดงผลบนหน้าอันดับ</h2>
            <input name="opt_in" type="hidden" value="0">
            <label class="flex! items-start gap-3!"><input class="mt-1 size-5 shrink-0" type="checkbox" name="opt_in" value="1" @checked($optIn)>{{ $consent }}</label>
            <p>ยกเลิกความยินยอมได้โดยเอาเครื่องหมายออกแล้วบันทึก</p>
            <button class="project-button">บันทึกความยินยอม</button>
        </form>
    @endcan
    <section class="project-card">
        <h2>คำขอลบบัญชีและข้อมูลส่วนบุคคล</h2>
        <p>ผู้ดูแลจะตรวจสอบข้อมูลและรายการคะแนนที่เกี่ยวข้องก่อนดำเนินการ บัญชียังคงใช้งานได้ระหว่างรอผล</p>
        @if($requests->first()?->resolved_at || $requests->isEmpty())
            <form method="post" action="{{ route('privacy.deletion') }}" class="grid gap-3">
                @csrf
                <label class="flex! items-center gap-2!"><input type="checkbox" name="confirm" value="1" required>ยืนยันว่าต้องการส่งคำขอลบข้อมูล</label>
                <button class="project-button">ส่งคำขอลบข้อมูล</button>
            </form>
        @endif
        @foreach($requests as $entry)
            <p>คำขอ #{{ $entry->id }} · {{ $entry->resolved_at ? 'ตรวจสอบแล้ว เลขอ้างอิง '.$entry->reference : 'รอตรวจสอบ' }}</p>
        @endforeach
        {{ $requests->links() }}
    </section>
</x-project-page>
