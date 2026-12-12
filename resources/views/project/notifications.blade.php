<x-project-page title="การแจ้งเตือน">
    <section class="project-card">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h2>ข้อความของฉัน</h2>
            <form method="post" action="{{ route('notices.read') }}">@csrf<button class="project-link">อ่านทั้งหมด</button></form>
        </div>
        @forelse($messages as $message)
            <div class="border-t pt-3 dark:border-slate-700">
                @if(!$message->read_at)<span class="project-tag">ใหม่</span>@endif
                <div class="my-1">{{ $message->data['message'] ?? 'มีการแจ้งเตือนใหม่' }}</div>
                <p>{{ $message->created_at->setTimezone(config('wellpoint.display_timezone'))->format('d/m/Y H:i') }}</p>
            </div>
        @empty
            <p>ยังไม่มีการแจ้งเตือน</p>
        @endforelse
        {{ $messages->links() }}
    </section>
    <form method="post" action="{{ route('notices.preferences') }}" class="project-card">
        @csrf
        <h2>ตั้งค่าการแจ้งเตือน</h2>
        @foreach($options as $key=>$label)
            <label class="flex! min-h-11 items-center gap-3!">
                <input type="checkbox" name="{{ $key }}" value="1" class="size-5 accent-brand-700" @checked($preferences[$key]??($key!=='push'))>
                {{ $label }}
            </label>
        @endforeach
        <button class="project-button">บันทึกการตั้งค่า</button>
    </form>
    <section class="project-card" data-push-settings data-key="{{ $publicKey }}" data-url="{{ route('notices.subscribe') }}">
        <h2>การแจ้งเตือนบนอุปกรณ์นี้</h2>
        <p>ลงทะเบียนแล้ว {{ $devices }} เครื่อง การเพิ่มเครื่องจะเปิด Web Push ให้บัญชีนี้</p>
        @if($publicKey)
            <button class="project-button" data-enable>เปิดแจ้งเตือนบนเครื่องนี้</button>
            <button class="project-link" data-disable>ยกเลิกการลงทะเบียนเครื่องนี้</button>
            <p role="status"></p>
        @else
            <p>ผู้ดูแลยังไม่ได้ตั้งค่า Web Push</p>
        @endif
    </section>
</x-project-page>
