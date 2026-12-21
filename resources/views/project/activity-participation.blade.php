@use('App\Services\ActivityService')
@use('Illuminate\Support\Str')

<x-project-page title="เพิ่มการเข้าร่วมกิจกรรม" admin>
    <x-slot:actions>
        <flux:button icon="arrow-left" :href="route('project.admin', 'activities')">กลับไปจัดการกิจกรรม</flux:button>
    </x-slot:actions>

    @if ($selected)
        <form class="project-card" method="post" action="{{ route('project.participations.store') }}">
            @csrf
            <input type="hidden" name="request_id" value="{{ Str::uuid() }}">
            <input type="hidden" name="member_id" value="{{ $selected->id }}">

            <div class="flex flex-wrap items-start justify-between gap-3">
                <div class="min-w-0">
                    <h2>บันทึกกิจกรรมให้ {{ $selected->name }}</h2>
                    <p>{{ $selected->department?->name ?? 'ยังไม่ระบุหน่วยงาน' }} · {{ $selected->email }}</p>
                </div>
                <flux:badge color="teal" class="shrink-0">ผู้เข้าร่วมที่อนุมัติแล้ว</flux:badge>
            </div>

            <flux:field>
                <flux:label>กิจกรรม</flux:label>
                <flux:select name="health_activity_id" required>
                    <flux:select.option value="" disabled :selected="old('health_activity_id') === null">เลือกกิจกรรม</flux:select.option>
                    @foreach ($activities as $activity)
                        <flux:select.option :value="$activity->id" :selected="(int) old('health_activity_id') === $activity->id">
                            {{ $activity->name }} · {{ $activity->category->name }} · {{ number_format($activity->points) }} คะแนน
                        </flux:select.option>
                    @endforeach
                </flux:select>
                <flux:error name="health_activity_id" />
            </flux:field>

            <flux:textarea name="note" label="หมายเหตุถึงผู้เข้าร่วม" description="ไม่บังคับ สูงสุด 500 ตัวอักษร" maxlength="500" rows="3">{{ old('note') }}</flux:textarea>

            @if ($activities->isEmpty())
                <flux:callout color="amber" icon="exclamation-triangle">
                    ยังไม่มีกิจกรรมที่เผยแพร่และเปิดรับการเข้าร่วมในขณะนี้
                </flux:callout>
            @endif

            <div class="flex flex-wrap items-center gap-3">
                <flux:button type="submit" variant="primary" icon="check" :disabled="$activities->isEmpty()">
                    ยืนยันการเข้าร่วม
                </flux:button>
                <flux:button :href="route('project.admin', ['activities', 'participation' => 1])">เลือกผู้เข้าร่วมคนอื่น</flux:button>
            </div>
        </form>
    @endif

    <section class="health-card p-0!" aria-label="เลือกผู้เข้าร่วม">
        <div class="grid gap-1 border-b border-slate-200 px-4 py-4 sm:px-6 dark:border-slate-800">
            <h2 class="font-semibold">เลือกผู้เข้าร่วม</h2>
            <p class="text-sm text-slate-500 dark:text-slate-400">ค้นหาเฉพาะผู้เข้าร่วมที่ได้รับอนุมัติและกำลังใช้งาน</p>
        </div>

        <form action="{{ route('project.admin', 'activities') }}" method="get" role="search" class="flex flex-wrap items-end gap-2 p-4 sm:px-6">
            <input type="hidden" name="participation" value="1">
            <div class="min-w-0 basis-full sm:flex-1">
                <flux:input type="search" name="q" label="ชื่อ อีเมล หรือรหัสบุคลากร" icon="magnifying-glass" :value="$search" maxlength="120" />
            </div>
            <flux:button type="submit" variant="filled">ค้นหา</flux:button>
            @if ($search !== '')
                <flux:button :href="route('project.admin', ['activities', 'participation' => 1])">ล้างการค้นหา</flux:button>
            @endif
        </form>

        <div class="divide-y divide-slate-200 dark:divide-slate-800">
            @forelse ($members as $member)
                <article @class([
                    'flex flex-wrap items-center justify-between gap-3 px-4 py-4 sm:px-6',
                    'bg-brand-50/70 dark:bg-brand-950/30' => $selected?->is($member),
                ])>
                    <div class="min-w-0">
                        <h3 class="font-semibold">{{ $member->name }}</h3>
                        <p class="truncate text-sm text-slate-500 dark:text-slate-400">
                            {{ $member->department?->name ?? 'ยังไม่ระบุหน่วยงาน' }} · {{ $member->employee_no ?: $member->email }}
                        </p>
                    </div>
                    <flux:button icon="user-plus" :variant="$selected?->is($member) ? 'primary' : 'outline'"
                        :href="route('project.admin', ['activities', 'participation' => 1, 'member' => $member->id, 'q' => $search, 'page' => $members->currentPage()])">
                        {{ $selected?->is($member) ? 'เลือกแล้ว' : 'เลือก' }}
                    </flux:button>
                </article>
            @empty
                <div class="grid justify-items-center gap-2 px-4 py-12 text-center">
                    <flux:icon.inbox class="size-10 text-slate-400" />
                    <h2 class="font-semibold">ไม่พบผู้เข้าร่วมที่พร้อมบันทึกกิจกรรม</h2>
                </div>
            @endforelse
        </div>

        @if ($members->hasPages())
            <div class="border-t border-slate-200 p-4 dark:border-slate-800">{{ $members->links() }}</div>
        @endif
    </section>
</x-project-page>
