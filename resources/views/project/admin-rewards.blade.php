@php
    $catalogueUrl = route('project.admin', 'rewards');
    $pickupsUrl = route('project.admin', ['rewards', 'tab' => 'pickups']);
    $zone = config('wellpoint.display_timezone');
@endphp

<x-project-page title="จัดการรางวัล" admin>
    <x-slot:actions>
        <div class="grid w-full grid-cols-2 gap-2 sm:flex sm:w-auto">
            <flux:modal.trigger name="collect-reward">
                <flux:button icon="qr-code" class="min-h-11">ส่งมอบรางวัล</flux:button>
            </flux:modal.trigger>
            <flux:button icon="plus" variant="primary" class="min-h-11" :href="route('project.admin', ['rewards', 'create' => 1])">เพิ่มรางวัล</flux:button>
        </div>
    </x-slot:actions>

    <x-project-summary label="สรุปรางวัลและทางลัด" :cards="[
            ['รางวัลทั้งหมด', $total, 'gift', $catalogueUrl, 'bg-brand-50 text-brand-700 dark:bg-brand-950 dark:text-brand-300'],
            ['ของหมด', $empty, 'archive-box-x-mark', route('project.admin', ['rewards', 'status' => 'empty']), 'bg-rose-50 text-rose-600 dark:bg-rose-950 dark:text-rose-300'],
            ['รอรับของ', $waiting, 'clock', route('project.admin', ['rewards', 'tab' => 'pickups', 'status' => 'approved']), 'bg-amber-50 text-amber-700 dark:bg-amber-950 dark:text-amber-300'],
        ]" />

    <section class="health-card p-0!" aria-label="{{ $pickups ? 'รายการแลกของสมาชิก' : 'คลังรางวัล' }}">
        <nav class="flex gap-5 border-b border-slate-200 px-4 sm:gap-8 sm:px-6 dark:border-slate-800" aria-label="ข้อมูลรางวัล">
            @foreach ([[$catalogueUrl, 'คลังรางวัล', 'cube', !$pickups], [$pickupsUrl, 'รายการแลก', 'ticket', $pickups]] as [$href, $label, $icon, $current])
                <a href="{{ $href }}" @if ($current) aria-current="page" @endif
                    class="flex min-h-14 items-center gap-2 border-b-2 border-transparent text-sm font-semibold text-slate-500 hover:text-brand-700 aria-[current=page]:border-brand-600 aria-[current=page]:text-brand-700 sm:text-base dark:text-slate-400 dark:hover:text-brand-300 dark:aria-[current=page]:text-brand-300">
                    <flux:icon :name="$icon" class="size-5" /> {{ $label }}
                </a>
            @endforeach
        </nav>

        <form action="{{ $catalogueUrl }}" method="get" role="search" class="grid grid-cols-[minmax(0,1fr)_auto] gap-2 p-4 sm:grid-cols-[minmax(0,1fr)_11rem_auto] sm:px-6">
            @if ($pickups)
                <input type="hidden" name="tab" value="pickups">
            @endif
            <div class="col-span-2 min-w-0 sm:col-span-1">
                <flux:input type="search" name="q" icon="magnifying-glass" :value="$search" maxlength="120"
                    :placeholder="$pickups ? 'ชื่อสมาชิก รางวัล หรือเลขรายการ' : 'ค้นหาชื่อรางวัล'" aria-label="คำค้นหา" />
            </div>
            <flux:select name="status" aria-label="กรองตามสถานะ">
                <flux:select.option value="">ทุกสถานะ</flux:select.option>
                @foreach ($statuses as $key => $label)
                    <flux:select.option :value="$key" :selected="$status === $key">{{ $label }}</flux:select.option>
                @endforeach
            </flux:select>
            <flux:button type="submit" variant="filled">ค้นหา</flux:button>
        </form>
        @if ($search !== '' || $status !== '')
            <div class="flex items-center justify-between px-4 pb-2 text-sm sm:px-6">
                <span>พบ {{ number_format($items->total()) }} รายการ</span>
                <a href="{{ $pickups ? $pickupsUrl : $catalogueUrl }}" class="project-link">ล้างตัวกรอง</a>
            </div>
        @endif

        @if ($items->isNotEmpty())
            <div class="hidden grid-cols-[minmax(0,1fr)_7rem_7rem_7rem_6rem] items-center gap-3 bg-slate-50 px-6 py-3 text-sm font-medium text-slate-600 md:grid dark:bg-slate-800 dark:text-slate-300" aria-hidden="true">
                <span>{{ $pickups ? 'สมาชิก / รางวัล' : 'รางวัล / ช่วงเวลาแลก' }}</span>
                <span class="text-right">WellPoint</span>
                <span class="text-right">{{ $pickups ? 'วันที่แลก' : 'คงเหลือ' }}</span>
                <span class="text-center">สถานะ</span>
                <span class="text-right">{{ $pickups ? 'เลขรายการ' : '' }}</span>
            </div>
        @endif
        <div class="divide-y divide-slate-200 dark:divide-slate-800">
            @forelse ($items as $row)
                @php
                    if ($pickups) {
                        $state = $row->status === 'approved' && $row->expires_at?->isPast() ? 'expired' : $row->status;
                        $stateLabel = $statuses[$state];
                        $badge = match ($state) {
                            'collected' => 'green', 'approved', 'pending' => 'amber', default => 'zinc',
                        };
                    } else {
                        [$stateLabel, $badge] = match (true) {
                            !$row->is_active => ['ปิดใช้งาน', 'zinc'],
                            $row->stock_quantity === 0 => ['ของหมด', 'red'],
                            (bool) $row->available_until?->isPast() => ['สิ้นสุดแล้ว', 'zinc'],
                            (bool) $row->available_from?->isFuture() => ['ยังไม่เริ่ม', 'blue'],
                            default => ['พร้อมแลก', 'green'],
                        };
                        $start = $row->available_from?->setTimezone($zone)->format('d/m/Y');
                        $end = $row->available_until?->setTimezone($zone)->format('d/m/Y');
                    }
                @endphp
                <article class="grid grid-cols-[minmax(0,1fr)_auto] items-center gap-3 px-4 py-4 last:rounded-b-3xl hover:bg-slate-50/70 md:grid-cols-[minmax(0,1fr)_7rem_7rem_7rem_6rem] md:px-6 dark:hover:bg-slate-800/60">
                    <div class="min-w-0">
                        <h2 class="font-semibold">{{ $pickups ? $row->user->name : $row->name }}</h2>
                        <p class="mt-1 text-xs leading-5 text-slate-500 dark:text-slate-400">
                            @if ($pickups)
                                {{ $row->reward->name }}
                            @elseif ($start && $end)
                                {{ $start }} – {{ $end }}
                            @else
                                {{ $start ? 'ตั้งแต่ '.$start : ($end ? 'ถึง '.$end : 'ไม่จำกัดเวลา') }}
                            @endif
                        </p>
                    </div>
                    <div class="col-start-2 row-start-1 justify-self-end md:col-start-4 md:justify-self-center">
                        <flux:badge :color="$badge" size="sm" rounded>{{ $stateLabel }}</flux:badge>
                    </div>
                    <div class="flex flex-wrap items-center gap-x-4 gap-y-1 text-sm tabular-nums md:contents">
                        <div class="font-semibold text-brand-700 md:col-start-2 md:row-start-1 md:text-right dark:text-brand-300">
                            {{ number_format($pickups ? $row->points_spent : $row->points_cost) }} <span class="md:sr-only">WellPoint</span>
                        </div>
                        <div class="md:col-start-3 md:row-start-1 md:text-right">
                            @if ($pickups)
                                {{ $row->redeemed_at->setTimezone($zone)->format('d/m/Y H:i') }}
                            @else
                                <span class="md:sr-only">เหลือ</span>
                                <strong @class(['text-rose-600 dark:text-rose-300' => !$row->stock_quantity])>{{ number_format($row->stock_quantity) }}</strong> ชิ้น
                            @endif
                        </div>
                    </div>
                    <div class="justify-self-end md:col-start-5 md:row-start-1">
                        @if ($pickups)
                            <span class="font-mono text-sm"><span class="sr-only">เลขรายการ</span>#{{ strtoupper(substr($row->redemption_code, 0, 8)) }}</span>
                        @else
                            <flux:button icon="pencil-square" :aria-label="'แก้ไข '.$row->name"
                                :href="route('project.admin', ['rewards', 'edit' => $row->id, ...request()->only('q', 'status', 'page')])">แก้ไข</flux:button>
                        @endif
                    </div>
                </article>
            @empty
                <div class="grid justify-items-center gap-2 px-4 py-12 text-center">
                    <flux:icon.inbox class="size-10 text-slate-400" />
                    <h2 class="font-semibold">{{ $search !== '' || $status !== '' ? 'ไม่พบรายการที่ตรงกับตัวกรอง' : ($pickups ? 'ยังไม่มีรายการแลกรางวัล' : 'ยังไม่มีรางวัลในคลัง') }}</h2>
                    @if (!$pickups && !$total)
                        <p class="text-sm text-slate-500 dark:text-slate-400">กด “เพิ่มรางวัล” เพื่อกำหนดคะแนนและจำนวนชิ้นที่เปิดให้แลก</p>
                    @endif
                </div>
            @endforelse
        </div>
        @if ($items->hasPages())
            <div class="border-t border-slate-200 p-4 dark:border-slate-800">{{ $items->links() }}</div>
        @endif
    </section>

    <flux:modal name="collect-reward" class="w-full min-w-0 max-w-lg">
        <form class="project-card gap-4! bg-transparent! p-0! shadow-none! ring-0!" method="post" action="{{ route('project.collect') }}"
            x-data @if ($errors->has('code')) x-init="$nextTick(() => $flux.modal('collect-reward').show())" @endif>
            @csrf
            <h2 class="pr-8">ส่งมอบรางวัล</h2>
            <p>ตรวจชื่อสมาชิกและรางวัล แล้วใช้รหัสจากหน้ารับรางวัลของสมาชิก</p>
            <x-code-input pickup />
            @error('code') <div role="alert" class="text-sm text-rose-600 dark:text-rose-300">{{ $message }}</div> @enderror
            <button class="project-button"><flux:icon.check-circle class="size-5" /> ยืนยันว่ามอบของแล้ว</button>
        </form>
    </flux:modal>
</x-project-page>
