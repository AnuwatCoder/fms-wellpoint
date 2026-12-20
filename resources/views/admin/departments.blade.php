<x-project-page title="จัดการหน่วยงาน" admin>
    <form class="project-card" method="post" action="{{ route('admin.departments.save',$editing) }}">
        @csrf
        <h2>{{ $editing ? 'แก้ไขหน่วยงาน' : 'เพิ่มหน่วยงาน' }}</h2>
        <div class="grid gap-3 sm:grid-cols-2">
            <label>รหัสหน่วยงาน<input required maxlength="50" name="code" value="{{ old('code',$editing?->code) }}"></label>
            <label>ชื่อหน่วยงาน<input required maxlength="255" name="name" value="{{ old('name',$editing?->name) }}"></label>
            <label>หน่วยงานแม่
                <select name="parent_id">
                    <option value="">ไม่มีหน่วยงานแม่</option>
                    @foreach($parents as $parent)
                        <option value="{{ $parent->id }}" @selected(old('parent_id',$editing?->parent_id)==$parent->id)>{{ $parent->name }}</option>
                    @endforeach
                </select>
            </label>
            <label>สถานะ
                <select name="is_active"><option value="1">เปิดใช้งาน</option><option value="0" @selected(!old('is_active',$editing?->is_active ?? true))>ปิดใช้งาน</option></select>
            </label>
        </div>
        <div class="flex gap-4"><button class="project-button">บันทึกหน่วยงาน</button>@if($editing)<a class="project-link" href="{{ route('admin.departments') }}">ยกเลิก</a>@endif</div>
    </form>
    <section class="project-card">
        <h2>หน่วยงานทั้งหมด {{ number_format($items->total()) }} แห่ง</h2>
        @forelse($items as $item)
            <div class="flex items-center justify-between gap-3 border-t pt-3 dark:border-slate-700">
                <div>
                    <strong>{{ $item->code }} · {{ $item->name }}</strong>
                    <p>{{ $item->parent?->name ?? 'หน่วยงานหลัก' }} · {{ $item->users_count }} คน · {{ $item->is_active ? 'เปิดใช้งาน' : 'ปิดใช้งาน' }}</p>
                </div>
                <a class="project-link" href="{{ route('admin.departments',['edit'=>$item]) }}">แก้ไข</a>
            </div>
        @empty
            <p>ยังไม่มีหน่วยงาน</p>
        @endforelse
        {{ $items->links() }}
    </section>
</x-project-page>
