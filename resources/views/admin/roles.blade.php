<x-project-page title="สิทธิ์และบทบาทผู้ใช้" admin>
    <section class="project-card">
        <form class="flex flex-wrap items-end gap-2">
            <label class="grow">ค้นหาบัญชีที่อนุมัติแล้ว<input type="search" name="q" value="{{ $search }}" maxlength="120"></label>
            <button class="project-button">ค้นหา</button>
        </form>
        <p>บทบาทกำหนดชุดสิทธิ์ของบัญชี การบันทึกจะแทนที่บทบาทเดิมทั้งหมดและคงสิทธิ์ที่ให้กับบัญชีโดยตรง</p>
        @forelse($items as $item)
            <div class="border-t pt-3 dark:border-slate-700">
                <strong>{{ $item->name }}</strong><p>{{ $item->email }} · {{ $item->getRoleNames()->map(fn($name) => $roles[$name] ?? $name)->join(', ') }}</p>
                @if($item->isNot(auth()->user()) && !str_starts_with((string)$item->employee_no,'DEMO-'))
                    <details class="mt-2">
                        <summary class="cursor-pointer text-sm font-bold">เปลี่ยนบทบาท</summary>
                        <form method="post" action="{{ route('admin.roles.assign',$item) }}" class="mt-3 flex flex-wrap items-end gap-3">
                            @csrf
                            <label>บทบาทใหม่<select name="role" required>
                                <option value="">เลือกบทบาท</option>
                                @foreach($roles as $value=>$label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
                            </select></label>
                            <label class="flex! min-h-11 items-center gap-2!"><input required type="checkbox" name="confirm" value="1">ยืนยันเปลี่ยนสิทธิ์</label>
                            <button class="project-button">บันทึกบทบาท</button>
                        </form>
                    </details>
                @endif
            </div>
        @empty
            <p>ไม่พบบัญชี</p>
        @endforelse
        {{ $items->links() }}
    </section>
</x-project-page>
