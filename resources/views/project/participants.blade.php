@php
    $base = route('admin.participants.index');
    $zone = config('wellpoint.display_timezone');
@endphp

<x-project-page title="จัดการผู้เข้าร่วม" admin>
    <x-project-summary label="สรุปผู้เข้าร่วมและทางลัด" :cards="[
        ['ทั้งหมด', $total, 'users', $base, 'bg-indigo-50 text-indigo-700 dark:bg-indigo-950 dark:text-indigo-300'],
        ['รออนุมัติ', $pending, 'clock', route('admin.participants.index', ['status' => 'pending']), 'bg-amber-50 text-amber-700 dark:bg-amber-950 dark:text-amber-300'],
        ['อนุมัติแล้ว', $approved, 'check-circle', route('admin.participants.index', ['status' => 'approved']), 'bg-brand-50 text-brand-700 dark:bg-brand-950 dark:text-brand-300'],
    ]" />

    <section class="health-card p-0!" aria-label="รายชื่อผู้เข้าร่วม">
        <form action="{{ $base }}" method="get" role="search" class="grid grid-cols-[minmax(0,1fr)_auto] gap-2 p-4 sm:grid-cols-[minmax(0,1fr)_11rem_auto] sm:px-6">
            <div class="col-span-2 min-w-0 sm:col-span-1">
                <flux:input type="search" name="q" icon="magnifying-glass" :value="$search" maxlength="120"
                    placeholder="ชื่อ อีเมล หรือรหัสพนักงาน" aria-label="ค้นหาผู้เข้าร่วม" />
            </div>
            <flux:select name="status" aria-label="กรองตามสถานะ">
                <flux:select.option value="">ทุกสถานะ</flux:select.option>
                @foreach ($statuses as $key => $label)
                    <flux:select.option :value="$key" :selected="$filter === $key">{{ $label }}</flux:select.option>
                @endforeach
            </flux:select>
            <flux:button type="submit" variant="filled">ค้นหา</flux:button>
        </form>
        @if ($search !== '' || $filter !== '')
            <div class="flex items-center justify-between px-4 pb-2 text-sm sm:px-6">
                <span>พบ {{ number_format($items->total()) }} คน</span>
                <a href="{{ $base }}" class="project-link">ล้างตัวกรอง</a>
            </div>
        @endif

        <div class="divide-y divide-slate-200 dark:divide-slate-800">
            @forelse ($items as $participant)
                @php
                    $state = $participant->participationStatus();
                    $color = match ($state) {
                        'pending' => 'amber', 'approved' => 'green', 'rejected' => 'red', default => 'zinc',
                    };
                    $modal = 'participant-'.$participant->id;
                    $url = route('admin.participants.update', $participant);
                @endphp
                <article class="flex flex-wrap items-center justify-between gap-3 px-4 py-4 sm:px-6">
                    <div class="min-w-0 basis-full sm:flex-1">
                        <h2 class="font-semibold wrap-anywhere">{{ $participant->name }}</h2>
                        <p class="truncate text-sm text-slate-600 dark:text-slate-300">{{ $participant->email }}</p>
                        <p class="mt-1 text-xs leading-5 text-slate-500 dark:text-slate-400">
                            {{ $participant->department?->name ?? 'ยังไม่ระบุหน่วยงาน' }}
                            · สมัคร {{ $participant->created_at?->setTimezone($zone)->format('d/m/Y') }}
                        </p>
                    </div>
                    <flux:badge :color="$color" size="sm" rounded>{{ $statuses[$state] }}</flux:badge>
                    <flux:modal.trigger :name="$modal">
                        <flux:button :variant="$state === 'pending' ? 'primary' : 'outline'" :aria-label="'จัดการ '.$participant->name">
                            {{ $state === 'pending' ? 'ตรวจคำขอ' : 'จัดการ' }}
                        </flux:button>
                    </flux:modal.trigger>
                    <flux:modal :name="$modal" class="w-full min-w-0 max-w-lg">
                        <div class="space-y-4">
                            <div class="pr-8 wrap-anywhere">
                                <flux:heading size="lg">{{ $participant->name }}</flux:heading>
                                <flux:text>{{ $participant->email }}</flux:text>
                                @if ($participant->employee_no)
                                    <flux:text>รหัสพนักงาน {{ $participant->employee_no }}</flux:text>
                                @endif
                            </div>
                            @if ($state === 'approved')
                                <form method="post" action="{{ $url }}" class="space-y-4">
                                    @csrf
                                    @method('PATCH')
                                    <flux:select name="department_id" label="หน่วยงาน">
                                        <flux:select.option value="">ไม่ระบุหน่วยงาน</flux:select.option>
                                        @foreach ($departments as $department)
                                            <flux:select.option :value="$department->id" :selected="$participant->department_id === $department->id">{{ $department->name }}</flux:select.option>
                                        @endforeach
                                    </flux:select>
                                    <flux:button type="submit" variant="primary" name="decision" value="department" class="w-full">บันทึกหน่วยงาน</flux:button>
                                </form>
                                <flux:separator />
                            @endif
                            <form method="post" action="{{ $url }}" class="space-y-4">
                                @csrf
                                @method('PATCH')
                                @switch($state)
                                    @case('pending')
                                        <flux:text>ตรวจสอบข้อมูลก่อนอนุมัติ เมื่ออนุมัติแล้วผู้สมัครจะเข้าสู่ระบบและตั้งค่าโปรไฟล์สุขภาพได้</flux:text>
                                        <div class="grid grid-cols-2 gap-2">
                                            <flux:button type="submit" name="decision" value="reject">ไม่อนุมัติ</flux:button>
                                            <flux:button type="submit" name="decision" value="approve" variant="primary">อนุมัติ</flux:button>
                                        </div>
                                        @break
                                    @case('rejected')
                                        <flux:text>คำขอนี้ไม่ผ่านการอนุมัติ คุณสามารถนำกลับมาตรวจสอบอีกครั้งได้</flux:text>
                                        <flux:button type="submit" name="decision" value="reopen" class="w-full">นำกลับไปรออนุมัติ</flux:button>
                                        @break
                                    @case('approved')
                                        <flux:text>เมื่อระงับ ผู้เข้าร่วมจะเข้าใช้งานไม่ได้จนกว่าผู้ดูแลจะเปิดใช้งานอีกครั้ง</flux:text>
                                        <flux:button type="submit" name="decision" value="suspend" variant="danger" class="w-full">ระงับการใช้งาน</flux:button>
                                        @break
                                    @case('suspended')
                                        <flux:text>บัญชีนี้ถูกระงับ ผู้เข้าร่วมจะเข้าสู่ระบบได้อีกครั้งเมื่อเปิดใช้งาน</flux:text>
                                        <flux:button type="submit" name="decision" value="restore" variant="primary" class="w-full">เปิดใช้งานอีกครั้ง</flux:button>
                                        @break
                                @endswitch
                            </form>
                        </div>
                    </flux:modal>
                </article>
            @empty
                <div class="grid justify-items-center gap-2 px-4 py-12 text-center">
                    <flux:icon.inbox class="size-10 text-slate-400" />
                    <h2 class="font-semibold">{{ $search !== '' || $filter !== '' ? 'ไม่พบผู้เข้าร่วมที่ตรงกับตัวกรอง' : 'ยังไม่มีผู้เข้าร่วม' }}</h2>
                </div>
            @endforelse
        </div>
        @if ($items->hasPages())
            <div class="border-t border-slate-200 p-4 dark:border-slate-800">{{ $items->links() }}</div>
        @endif
    </section>
</x-project-page>
