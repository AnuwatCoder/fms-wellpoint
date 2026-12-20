<x-project-page title="ปฏิทินกิจกรรม">
    <section class="project-card">
        <div class="flex items-center justify-between gap-2">
            <a class="project-link px-2" aria-label="เดือนก่อน" href="{{ route('calendar.index',['month'=>$month->subMonth()->format('Y-m')]) }}"><flux:icon.chevron-left class="size-5" /></a>
            <h2>{{ $month->locale('th')->translatedFormat('F') }} {{ $month->year + 543 }}</h2>
            <a class="project-link px-2" aria-label="เดือนถัดไป" href="{{ route('calendar.index',['month'=>$month->addMonth()->format('Y-m')]) }}"><flux:icon.chevron-right class="size-5" /></a>
        </div>
        <div class="grid grid-cols-7 gap-1 text-center text-sm tabular-nums">
            @foreach(['อา','จ','อ','พ','พฤ','ศ','ส'] as $weekday)
                <span class="py-1 font-bold text-slate-500 dark:text-slate-300">{{ $weekday }}</span>
            @endforeach
            @for($offset=0; $offset < $month->dayOfWeek; $offset++)<span></span>@endfor
            @for($index=0; $index < $month->daysInMonth; $index++)
                @php
                    $date = $month->addDays($index);
                    $key = $date->toDateString();
                    $selected = $day?->isSameDay($date);
                @endphp
                <a href="{{ route('calendar.index',['day'=>$key]) }}#agenda"
                    aria-label="{{ $date->format('d/m/Y') }}{{ isset($markers[$key]['start']) ? ' เริ่มกิจกรรม' : '' }}{{ isset($markers[$key]['end']) ? ' ปิดรับหลักฐาน' : '' }}"
                    @if($selected) aria-current="date" @endif
                    @class(['flex min-h-11 flex-col items-center justify-center gap-1 rounded-xl',
                        'bg-brand-700 font-bold text-white' => $selected,
                        'bg-slate-50 hover:bg-brand-50 dark:bg-slate-800 dark:hover:bg-brand-950' => !$selected,
                        'ring-2 ring-inset ring-brand-500' => $today->isSameDay($date)])>
                    {{ $date->day }}
                    <span class="flex h-1.5 gap-1">
                        @isset($markers[$key]['start'])<span class="size-1.5 rounded-full bg-sky-400"></span>@endisset
                        @isset($markers[$key]['end'])<span class="size-1.5 rounded-full bg-amber-500"></span>@endisset
                    </span>
                </a>
            @endfor
        </div>
        <div class="flex flex-wrap items-center gap-3 text-xs">
            <span class="flex items-center gap-1"><span class="size-2 rounded-full bg-sky-400"></span>เริ่มกิจกรรม</span>
            <span class="flex items-center gap-1"><span class="size-2 rounded-full bg-amber-500"></span>ปิดรับหลักฐาน</span>
            <a class="project-link ms-auto" href="{{ route('calendar.index') }}">ตั้งแต่วันนี้</a>
        </div>
    </section>
    <section class="project-card scroll-mt-20" id="agenda">
        <h2>{{ $day ? 'กิจกรรมวันที่ '.$day->format('d/m/Y') : (request()->filled('month') ? 'กิจกรรมประจำเดือน' : 'กิจกรรมที่เปิดรับและกำลังจะเริ่ม') }}</h2>
        @forelse($activities as $activity)
            <article class="flex flex-wrap items-center justify-between gap-3 border-t pt-3 dark:border-slate-700">
                <div>
                    <h3>{{ $activity->name }}</h3>
                    <p>เริ่ม {{ $activity->starts_at?->timezone(config('wellpoint.display_timezone'))->format('d/m/Y H:i') ?? 'ได้ทันที' }} · สิ้นสุด {{ $activity->ends_at?->timezone(config('wellpoint.display_timezone'))->format('d/m/Y H:i') ?? 'ไม่กำหนด' }}</p>
                </div>
                @if($activity->ends_at?->isPast())
                    <span class="project-tag">สิ้นสุดแล้ว</span>
                @elseif($activity->starts_at?->isFuture())
                    <span class="project-tag">เร็ว ๆ นี้</span>
                @else
                    <a class="project-link" href="{{ route('activities.index',['focus'=>$activity]) }}">เข้าร่วมกิจกรรม</a>
                @endif
            </article>
        @empty
            <p>ไม่มีกิจกรรมในช่วงนี้</p>
        @endforelse
        {{ $activities->links() }}
    </section>
</x-project-page>
