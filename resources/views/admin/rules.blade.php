<x-project-page title="ตั้งค่าเกณฑ์คะแนน" admin>
    <form class="project-card" action="{{ route('admin.rules.save', $editing) }}" method="post">
        @csrf
        <h2>{{ $editing ? 'แก้ไข' : 'เพิ่ม' }}เกณฑ์การเดิน</h2>
        <p>ใช้ช่วงก้าวที่มีค่าขั้นต่ำสูงสุดก่อน หากตรงกันจะใช้ลำดับน้อยก่อน เกณฑ์ใหม่มีผลเมื่อคำนวณคะแนนครั้งถัดไป คะแนนที่ให้ไปแล้วจะไม่ถูกหักย้อนหลัง</p>
        <label>ชื่อเกณฑ์<input name="name" maxlength="150" value="{{ old('name',$editing?->name) }}" required></label>
        <div class="grid gap-3 sm:grid-cols-2">
            @foreach(['minimum_value'=>['ก้าวขั้นต่ำ',0],'maximum_value'=>['ก้าวสูงสุด (เว้นว่างได้)',null],'points'=>['คะแนน',0],'daily_cap'=>['เพดานต่อวันของเกณฑ์นี้ (เว้นว่างได้)',null],'priority'=>['ลำดับ',100]] as $key=>[$label,$default])
                <label>{{ $label }}<input type="number" min="0" name="{{ $key }}" value="{{ old($key,$editing?->$key ?? $default) }}" @required($default !== null)></label>
            @endforeach
            <label>สถานะ<select name="is_active"><option value="1">เปิดใช้งาน</option><option value="0" @selected(!old('is_active',$editing?->is_active ?? true))>ปิดใช้งาน</option></select></label>
            <label>วันที่เริ่ม<input type="date" name="effective_from" value="{{ old('effective_from',$editing?->effective_from?->toDateString()) }}" required></label>
            <label>วันที่สิ้นสุด (เว้นว่างได้)<input type="date" name="effective_until" value="{{ old('effective_until',$editing?->effective_until?->toDateString()) }}"></label>
        </div>
        <div class="flex items-center gap-3"><button class="project-button">บันทึกเกณฑ์</button>@if($editing)<a class="project-link" href="{{ route('admin.rules') }}">ยกเลิก</a>@endif</div>
    </form>
    <section class="project-card">
        <h2>เกณฑ์ทั้งหมด</h2>
        @forelse($items as $item)
            <div class="flex items-center justify-between gap-3 border-t pt-3 dark:border-slate-700">
                <div>
                    <strong>{{ $item->name }} · {{ $item->points }} คะแนน</strong>
                    <p>{{ $item->effective_from->toDateString() }} ถึง {{ $item->effective_until?->toDateString() ?? 'ไม่กำหนด' }} · {{ $item->is_active ? 'เปิด' : 'ปิด' }}</p>
                </div>
                <a class="project-link" href="{{ route('admin.rules',['edit'=>$item]) }}">แก้ไข</a>
            </div>
        @empty
            <p>ยังไม่มีเกณฑ์คะแนน</p>
        @endforelse
        {{ $items->links() }}
    </section>
</x-project-page>
