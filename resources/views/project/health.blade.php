<x-project-page :title="$goals ? 'เป้าหมายของฉัน' : 'สถิติสุขภาพของฉัน'">
    @if($goals)
        <section class="project-card">
            <h2>วันนี้เดินได้ {{ number_format($summary->todaySteps) }} จาก {{ number_format($summary->goal) }} ก้าว</h2>
            <progress class="h-4 w-full accent-brand-600" aria-label="ความคืบหน้าวันนี้" max="{{ $summary->goal }}" value="{{ min($summary->todaySteps,$summary->goal) }}"></progress>
            <p>ถึงเป้าหมายปัจจุบัน {{ $summary->goalDays }} วันในช่วง 7 วันที่ผ่านมา</p>
            <form action="{{ route('goals.update') }}" method="post" class="flex flex-wrap items-end gap-3">
                @csrf
                <label>เป้าหมายต่อวัน (ก้าว)
                    <input name="goal" type="number" min="100" max="{{ config('wellpoint.evidence.max_steps') }}" required value="{{ old('goal',$summary->goal) }}">
                </label>
                <button class="project-button">บันทึกเป้าหมาย</button>
            </form>
            @if($summary->suggestedGoal)<p>เป้าหมายจากประวัติการเดินของคุณ {{ number_format($summary->suggestedGoal) }} ก้าวต่อวัน</p>@endif
        </section>
    @else
        <x-project-metrics :items="['วันนี้ (ก้าว)' => $summary->todaySteps, 'รวม 7 วัน' => array_sum($summary->week), 'รวม 30 วัน' => array_sum($summary->days)]" />
        <section class="project-card">
            <h2>{{ $summary->insight() }}</h2>
            @foreach([7 => $summary->week, 30 => $summary->days] as $length => $period)
                <div class="border-t pt-3 dark:border-slate-700">
                    <strong>{{ $length }} วันล่าสุด</strong>
                    @php($average = $length === 7 ? $summary->weeklyAverage : $summary->monthlyAverage)
                    @if($average === null)
                        <p>ยังไม่มีก้าวที่ยืนยันในช่วงนี้</p>
                    @else
                        <p>เฉลี่ย {{ number_format($average) }} ก้าวต่อวันที่มีข้อมูล · ระยะทางประมาณ {{ number_format(array_sum($period)*0.0007,2) }} กม.</p>
                    @endif
                </div>
            @endforeach
            <p>ระยะทางคำนวณจากก้าวที่ยืนยันแล้ว โดยประมาณความยาวก้าวละ 70 ซม.</p>
        </section>
    @endif
    <section class="project-card">
        <h2>การเดิน 7 วันล่าสุด</h2>
        @foreach($summary->week as $index => $steps)
            <div class="flex items-center gap-3 text-sm tabular-nums">
                <span>{{ $today->subDays(6-$index)->format('d/m') }}</span>
                <progress class="h-3 min-w-0 flex-1 accent-brand-600" aria-label="ก้าววันที่ {{ $today->subDays(6-$index)->format('d/m') }}" max="{{ max($summary->goal, ...$summary->week) }}" value="{{ $steps ?? 0 }}"></progress>
                <span class="w-24 text-right">{{ $steps === null ? 'ไม่มีข้อมูล' : number_format($steps).' ก้าว' }}</span>
            </div>
        @endforeach
        @can('profile.manage')
            <a class="project-link" href="{{ route($goals ? 'health.index' : 'goals.index') }}">{{ $goals ? 'ดูสถิติสุขภาพ' : 'ปรับเป้าหมายของฉัน' }}</a>
        @endcan
    </section>
    @if(!$goals && $summary->recordedMonth)
        <section class="project-card">
            <h2>แนวโน้ม 30 วันล่าสุด</h2>
            <div class="flex h-32 items-end gap-1 border-b border-slate-300 dark:border-slate-600">
                @php($scale = max($summary->goal, ...$summary->days))
                @foreach($summary->days as $index => $steps)
                    @php($description = $today->subDays(29-$index)->format('d/m').' · '.($steps === null ? 'ไม่มีข้อมูล' : number_format($steps).' ก้าว'))
                    <span role="img" aria-label="{{ $description }}" title="{{ $description }}"
                        @class(['flex-1 rounded-t', 'bg-brand-500'=>$steps >= $summary->goal, 'bg-sky-400'=>$steps !== null && $steps < $summary->goal, 'bg-slate-300'=>$steps === null])
                        style="height: {{ max(2,round(100*($steps ?? 0)/$scale)) }}%"></span>
                @endforeach
            </div>
            <div class="flex justify-between text-xs"><span>{{ $today->subDays(29)->format('d/m') }}</span><span>วันนี้</span></div>
            <p>สีเขียวถึงเป้าหมายปัจจุบัน · สีฟ้าต่ำกว่าเป้าหมาย · สีเทาไม่มีข้อมูล</p>
        </section>
    @endif
</x-project-page>
