@use('App\Services\ActivityService')
@use('App\Services\ChallengeService')
@php
    $base = route('project.admin', $section);
    $queue = route('project.admin', ['activities', 'tab' => 'reviews']);
    $zone = config('wellpoint.display_timezone');
    [$icon, $column, $shortcut, $shortcutIcon, $shortcutUrl] = match ($section) {
        'activities' => ['clipboard-document-list', 'การส่ง / คะแนน', 'รอตรวจ', 'clock', $queue],
        'challenges' => ['flag', 'เป้าหมาย / โบนัส', 'ฉบับร่าง', 'document-text', route('project.admin', [$section, 'filter' => 'draft'])],
        'categories' => ['tag', 'กิจกรรมในหมวด', 'ปิดใช้งาน', 'eye-slash', route('project.admin', [$section, 'filter' => 'inactive'])],
        'badges' => ['check-badge', 'ผู้ได้รับเหรียญ', 'ปิดใช้งาน', 'eye-slash', route('project.admin', [$section, 'filter' => 'inactive'])],
    };
    $metrics = [...ChallengeService::METRICS, 'completed_challenges' => 'ภารกิจที่สำเร็จ'];
    $hasFilters = $search !== '' || $filter !== '' || ($section === 'activities' && !$reviews && $category);
@endphp

<x-project-page :title="'จัดการ'.$label" admin>
    <x-slot:actions>
        <div class="flex flex-wrap items-center gap-2">
            @if ($section === 'activities')
                <flux:button icon="user-plus" :href="route('project.admin', ['activities', 'participation' => 1])" class="min-h-11">เพิ่มการเข้าร่วม</flux:button>
                <flux:button icon="tag" :href="route('project.admin', 'categories')" class="min-h-11">หมวดหมู่</flux:button>
            @endif
            <flux:button variant="primary" icon="plus" class="min-h-11" :href="route('project.admin', [$section, 'create' => 1, ...($category && !$reviews ? ['category' => $category] : [])])">
                เพิ่ม{{ $label }}
            </flux:button>
        </div>
    </x-slot:actions>

    <x-project-summary :label="'สรุป'.$label.'และทางลัด'" :cards="[
        ['ทั้งหมด', $total, $icon, $base, 'bg-indigo-50 text-indigo-700 dark:bg-indigo-950 dark:text-indigo-300'],
        [$statuses[$activeKey], $active, 'check-circle', route('project.admin', [$section, 'filter' => $activeKey]), 'bg-brand-50 text-brand-700 dark:bg-brand-950 dark:text-brand-300'],
        [$shortcut, $other, $shortcutIcon, $shortcutUrl, 'bg-amber-50 text-amber-700 dark:bg-amber-950 dark:text-amber-300'],
    ]" />

    <section class="health-card p-0!" aria-label="{{ $reviews ? 'กิจกรรมรอตรวจ' : 'รายการ'.$label }}">
        @if ($section === 'activities')
            <nav class="flex gap-4 border-b border-slate-200 px-4 sm:gap-8 sm:px-6 dark:border-slate-800" aria-label="จัดการกิจกรรม">
                @foreach ([[$base, 'รายการกิจกรรม', !$reviews], [$queue, 'รอตรวจ', $reviews]] as [$href, $title, $current])
                    <a href="{{ $href }}" @if ($current) aria-current="page" @endif
                        class="flex min-h-14 items-center gap-2 border-b-2 border-transparent text-sm font-semibold text-slate-500 hover:text-brand-700 aria-[current=page]:border-brand-600 aria-[current=page]:text-brand-700 sm:text-base dark:text-slate-400 dark:aria-[current=page]:text-brand-300">
                        {{ $title }}
                        @if ($href === $queue)
                            <flux:badge color="amber" size="sm" rounded>{{ number_format($other) }}</flux:badge>
                        @endif
                    </a>
                @endforeach
            </nav>
        @endif

        <form action="{{ $base }}" method="get" role="search" class="flex flex-wrap items-center gap-2 p-4 sm:px-6">
            @if ($reviews)
                <input type="hidden" name="tab" value="reviews">
            @endif
            <div class="min-w-0 basis-full md:flex-1">
                <flux:input type="search" name="q" icon="magnifying-glass" :value="$search" maxlength="120"
                    :placeholder="$reviews ? 'ค้นหาชื่อสมาชิกหรือกิจกรรม' : 'ค้นหาชื่อ'.$label" aria-label="คำค้นหา" />
            </div>
            @if ($section === 'activities' && !$reviews)
                <div class="min-w-0 basis-full sm:basis-44">
                    <flux:select name="category" aria-label="กรองตามหมวดหมู่">
                        <flux:select.option value="">ทุกหมวดหมู่</flux:select.option>
                        @foreach ($categories as $group)
                            <flux:select.option :value="$group->id" :selected="$category === $group->id">{{ $group->name }}</flux:select.option>
                        @endforeach
                    </flux:select>
                </div>
            @endif
            <div class="min-w-0 flex-1 sm:flex-none sm:basis-44">
                <flux:select name="filter" :aria-label="$reviews ? 'ระดับความเสี่ยง' : 'สถานะ'">
                    <flux:select.option value="">{{ $reviews ? 'ทุกความเสี่ยง' : 'ทุกสถานะ' }}</flux:select.option>
                    @foreach ($options as $key => $text)
                        <flux:select.option :value="$key" :selected="$filter === $key">{{ $text }}</flux:select.option>
                    @endforeach
                </flux:select>
            </div>
            <flux:button type="submit" variant="filled">ค้นหา</flux:button>
        </form>
        @if ($hasFilters)
            <div class="flex items-center justify-between px-4 pb-2 text-sm sm:px-6">
                <span>พบ {{ number_format($items->total()) }} รายการ</span>
                <a href="{{ $reviews ? $queue : $base }}" class="project-link">ล้างตัวกรอง</a>
            </div>
        @endif

        @if ($items->isEmpty())
            <div class="grid justify-items-center gap-2 px-4 py-12 text-center">
                <flux:icon.inbox class="size-10 text-slate-400" />
                <h2 class="font-semibold">{{ $hasFilters ? 'ไม่พบรายการที่ตรงกับตัวกรอง' : ($reviews ? 'ไม่มีรายการรอตรวจ' : 'ยังไม่มี'.$label) }}</h2>
                @if (!$hasFilters && !$reviews)
                    <a href="{{ route('project.admin', [$section, 'create' => 1]) }}" class="project-link">เพิ่ม{{ $label }}แรก</a>
                @endif
            </div>
        @elseif ($reviews)
            @include('project.activity-reviews')
        @else
            <div class="hidden grid-cols-[minmax(0,1.3fr)_minmax(0,1fr)_7rem_6rem] gap-3 bg-slate-50 px-6 py-3 text-sm font-medium text-slate-600 md:grid dark:bg-slate-800 dark:text-slate-300" aria-hidden="true">
                <span>ชื่อ{{ $label }}</span>
                <span>{{ $column }}</span>
                <span class="text-center">สถานะ</span>
            </div>
            <div class="divide-y divide-slate-200 dark:divide-slate-800">
                @foreach ($items as $record)
                    @php
                        $state = $record->status ?? ($record->is_active ? 'active' : 'inactive');
                        $color = match ($state) {
                            'active', 'published' => 'green', 'draft' => 'amber', 'cancelled' => 'red', default => 'zinc',
                        };
                    @endphp
                    <article class="grid grid-cols-[minmax(0,1fr)_auto] items-center gap-3 px-4 py-4 last:rounded-b-3xl hover:bg-slate-50/70 md:grid-cols-[minmax(0,1.3fr)_minmax(0,1fr)_7rem_6rem] md:px-6 dark:hover:bg-slate-800/60">
                        <div class="min-w-0">
                            <h2 class="font-semibold">{{ $record->name }}</h2>
                            <div class="mt-1 text-xs leading-5 text-slate-500 dark:text-slate-400">
                                @if ($section === 'activities')
                                    {{ $record->category?->name }}
                                    @if (!$record->category?->is_active)
                                        <span class="text-amber-700 dark:text-amber-300">· ปิดหมวดหมู่</span>
                                    @endif
                                    · {{ ActivityService::FREQUENCIES[$record->frequency] }}
                                @elseif ($section === 'challenges')
                                    {{ ChallengeService::SCOPES[$record->scope_type] }} · ผู้เข้าร่วม {{ number_format($record->participants_count) }} คน
                                @elseif ($section === 'badges')
                                    {{ $metrics[$record->rule_configuration['metric'] ?? ''] ?? 'ยังไม่กำหนดเกณฑ์' }} · {{ number_format($record->rule_configuration['target'] ?? 0) }}
                                @elseif ($record->description)
                                    <p class="line-clamp-2">{{ $record->description }}</p>
                                @endif
                                @if (in_array($section, ['activities', 'challenges'], true) && ($record->starts_at || $record->ends_at))
                                    <p>{{ $record->starts_at?->setTimezone($zone)->format('d/m/Y') ?? 'ไม่จำกัด' }} – {{ $record->ends_at?->setTimezone($zone)->format('d/m/Y') ?? 'ไม่จำกัด' }}</p>
                                @endif
                            </div>
                        </div>
                        <div class="col-start-2 row-start-1 justify-self-end md:col-start-3 md:justify-self-center">
                            <flux:badge :color="$color" size="sm" rounded>{{ $statuses[$state] }}</flux:badge>
                        </div>
                        <div class="min-w-0 text-sm tabular-nums md:col-start-2 md:row-start-1">
                            @switch($section)
                                @case('categories')
                                    <a class="project-link" href="{{ route('project.admin', ['activities', 'category' => $record->id]) }}">
                                        {{ number_format($record->activities_count) }} กิจกรรม <flux:icon.arrow-right class="size-4" />
                                    </a>
                                    @break
                                @case('activities')
                                    <div>{{ ActivityService::MODES[$record->evidence_type] }}</div>
                                    <strong class="text-brand-700 dark:text-brand-300">{{ number_format($record->points) }} คะแนน/ครั้ง</strong>
                                    @if ($record->evidence_type === 'qr_code')
                                        <x-project-qr :code="\App\Services\ProjectQr::activity($record)" label="แสดง QR กิจกรรม" />
                                    @endif
                                    @break
                                @case('challenges')
                                    <div>{{ $metrics[$record->metric] }} {{ number_format($record->target_value) }}</div>
                                    <strong class="text-brand-700 dark:text-brand-300">โบนัส {{ number_format($record->bonus_points) }} คะแนน</strong>
                                    @break
                                @case('badges')
                                    <span class="flex items-center gap-2 font-semibold text-brand-700 dark:text-brand-300">
                                        <flux:icon.users class="size-4" /> <span class="md:sr-only">ได้รับแล้ว</span> {{ number_format($record->awards_count) }} คน
                                    </span>
                                    @break
                            @endswitch
                        </div>
                        <div class="justify-self-end md:col-start-4 md:row-start-1">
                            <flux:button icon="pencil-square" :aria-label="'แก้ไข '.$record->name" :href="route('project.admin', [$section, 'edit' => $record->id, ...$filters])">แก้ไข</flux:button>
                        </div>
                    </article>
                @endforeach
            </div>
        @endif
        @if ($items->hasPages())
            <div class="border-t border-slate-200 p-4 dark:border-slate-800">{{ $items->links() }}</div>
        @endif
    </section>
</x-project-page>
