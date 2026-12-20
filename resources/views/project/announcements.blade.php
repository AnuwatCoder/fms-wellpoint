<x-project-page :title="$admin ? 'จัดการประกาศ' : 'ข่าวประชาสัมพันธ์'" :admin="$admin">
    @if($admin)
        <form class="project-card" method="post" action="{{ route('admin.announcements.save',$editing?->id) }}">
            @csrf
            <h2>{{ $editing ? 'แก้ไขประกาศ' : 'สร้างประกาศ' }}</h2>
            <label>หัวข้อ<input name="title" required maxlength="150" value="{{ old('title',$editing?->title) }}"></label>
            <label>เนื้อหา<textarea required rows="4" name="body" maxlength="5000">{{ old('body',$editing?->body) }}</textarea></label>
            <div class="grid gap-3 sm:grid-cols-2">
                <label>เริ่มเผยแพร่ (เวลาไทย)<input type="datetime-local" required name="publish_at" value="{{ old('publish_at', now()->parse($editing?->publish_at)->timezone($zone)->format('Y-m-d\TH:i')) }}"></label>
                <label>สิ้นสุด (เว้นว่างได้)<input type="datetime-local" name="expires_at" value="{{ old('expires_at', $editing?->expires_at ? now()->parse($editing->expires_at)->timezone($zone)->format('Y-m-d\TH:i') : '') }}"></label>
            </div>
            <label>สถานะ<select name="is_published"><option value="0">ฉบับร่าง</option><option value="1" @selected(old('is_published',$editing?->is_published))>เผยแพร่ตามกำหนด</option></select></label>
            <div class="flex gap-3"><button class="project-button">บันทึกประกาศ</button>@if($editing)<a class="project-link" href="{{ route('admin.announcements') }}">ยกเลิก</a>@endif</div>
        </form>
    @endif
    @forelse($items as $item)
        <article class="project-card">
            <div class="flex items-center justify-between gap-2">
                <h2>{{ $item->title }}</h2>
                @if($admin)<a class="project-link" href="{{ route('admin.announcements',['edit'=>$item->id]) }}">แก้ไข</a>@endif
            </div>
            <p>{{ now()->parse($item->publish_at)->timezone($zone)->format('d/m/Y H:i') }}
                @if($admin)
                    · {{ !$item->is_published ? 'ฉบับร่าง' : (now()->parse($item->publish_at)->isFuture() ? 'รอเผยแพร่' : ($item->expires_at && now()->parse($item->expires_at)->isPast() ? 'สิ้นสุดแล้ว' : 'เผยแพร่แล้ว')) }}
                @endif
            </p>
            <div class="break-words whitespace-pre-line">{{ $item->body }}</div>
        </article>
    @empty
        <div class="project-card"><p>ยังไม่มีข่าวประชาสัมพันธ์</p></div>
    @endforelse
    {{ $items->links() }}
</x-project-page>
