<x-layouts::app title="ผู้ช่วยการเดิน">
    @php
        $today = \Carbon\CarbonImmutable::today(config('wellpoint.display_timezone'));
        $scale = max($summary->goal, ...$summary->week);
    @endphp
    <div class="mx-auto grid w-full min-w-0 max-w-5xl gap-5 text-slate-900 dark:text-slate-100">
        <header class="flex items-center justify-between gap-3">
            <div>
                <p class="text-sm font-semibold text-brand-700 dark:text-brand-300">FMS WellPoint</p>
                <h1 class="health-title mt-1">ผู้ช่วยการเดิน</h1>
            </div>
            <a href="{{ route('dashboard') }}" class="project-link"><flux:icon.house class="size-4" /> หน้าหลัก</a>
        </header>
        @if (session('success') || $errors->any())
            <p role="status" class="rounded-2xl bg-brand-100 p-4 text-sm text-brand-900 dark:bg-brand-900 dark:text-brand-100">{{ session('success') ?? $errors->first() }}</p>
        @endif

        <section class="health-card grid gap-5 md:grid-cols-2 md:items-center">
            <div>
                <h2 class="health-heading text-brand-700 dark:text-brand-300"><flux:icon.footprints class="size-5" /> ก้าวเฉลี่ย 7 วันล่าสุด</h2>
                <p class="mt-2 text-4xl font-bold tabular-nums">{{ $summary->weeklyAverage === null ? '—' : number_format($summary->weeklyAverage) }} <span class="text-base font-medium text-slate-500 dark:text-slate-400">ก้าวต่อวัน</span></p>
                <p class="mt-2 text-sm leading-6">{{ $summary->insight() }}</p>
                <dl class="mt-4 flex flex-wrap gap-x-7 gap-y-2 border-t border-slate-100 dark:border-slate-800 pt-3 text-sm">
                    <div>
                        <dt class="text-slate-500 dark:text-slate-400">เฉลี่ย 30 วัน</dt>
                        <dd class="font-semibold">{{ $summary->monthlyAverage === null ? '—' : number_format($summary->monthlyAverage).' ก้าว' }}</dd>
                    </div>
                    <div>
                        <dt class="text-slate-500 dark:text-slate-400">วันที่มีข้อมูล</dt>
                        <dd class="font-semibold">{{ $summary->recordedWeek }}/7 · {{ $summary->recordedMonth }}/30 วัน</dd>
                    </div>
                </dl>
            </div>
            <div class="min-w-0 rounded-2xl bg-slate-50 p-4 dark:bg-slate-950/50">
                <p class="flex items-center gap-2 text-sm font-semibold"><span class="size-2.5 rounded-full bg-amber-400"></span> ถึงเป้าหมายปัจจุบัน {{ $summary->goalDays }} จาก 7 วัน</p>
                <ol class="mt-4 grid grid-cols-7 gap-2 text-center text-xs text-slate-500 dark:text-slate-400">
                    @foreach ($summary->week as $i => $steps)
                        @php($date = $today->subDays(6 - $i))
                        <li>
                            <span class="sr-only">{{ $date->format('d/m') }} {{ $steps === null ? 'ไม่มีข้อมูล' : number_format($steps).' ก้าว' }}</span>
                            <div aria-hidden="true" title="{{ $steps === null ? 'ไม่มีข้อมูล' : number_format($steps).' ก้าว' }}" class="mx-auto flex h-20 w-full max-w-6 items-end justify-center overflow-hidden rounded-full bg-slate-200/60 dark:bg-slate-800">
                                @if ($steps === null)
                                    <span class="pb-2">–</span>
                                @else
                                    <span class="w-full rounded-full {{ $steps >= $summary->goal ? 'bg-amber-400' : 'bg-brand-500' }}" style="height: {{ round(100 * $steps / $scale) }}%"></span>
                                @endif
                            </div>
                            <span aria-hidden="true" class="mt-2 block">{{ $loop->last ? 'วันนี้' : $date->format('d') }}</span>
                        </li>
                    @endforeach
                </ol>
            </div>
            <p class="text-xs leading-5 text-slate-500 dark:text-slate-400 md:col-span-2">เฉลี่ยเฉพาะวันที่มีก้าวยืนยัน รวมวันนี้ · ขีดแสดงวันที่ไม่มีข้อมูล</p>
        </section>

        <div class="grid min-w-0 items-start gap-5 md:grid-cols-2">
            <section class="project-card">
                <div class="flex items-center gap-2 text-brand-700 dark:text-brand-300">
                    <flux:icon.light-bulb class="size-6" />
                    <h2>ลองทำวันนี้</h2>
                </div>
                <p>{{ $summary->tip() }}</p>
                @if ($summary->recordedWeek < 3)
                    @can('steps.submit')
                        <a href="{{ route('steps.evidence') }}" class="project-link">ส่งหลักฐานจำนวนก้าว <flux:icon.arrow-right class="size-4" /></a>
                    @endcan
                @elseif ($aiEnabled)
                    <form method="POST" action="{{ route('coach.advice') }}" class="grid gap-3 border-t border-slate-200 pt-4 dark:border-slate-700" x-data="memberCoach" x-on:submit.prevent="requestAdvice($el)">
                        @csrf
                        <template x-if="!answer">
                            <div class="grid gap-3">
                                <label class="flex! cursor-pointer items-start gap-3! text-sm leading-6">
                                    <input type="checkbox" name="consent" value="1" required class="mt-1 size-4 shrink-0 accent-brand-700" x-model="consent">
                                    <span>อนุญาตให้ส่งเฉพาะแนวโน้มการเดิน ความครบถ้วนของข้อมูล และผลเทียบเป้าหมายให้ผู้ให้บริการ AI ในครั้งนี้ โดยไม่ส่งชื่อ รูปภาพ หรือจำนวนก้าว</span>
                                </label>
                                <button type="submit" class="project-button gap-2 disabled:opacity-50" x-bind:disabled="!consent || busy">
                                    <flux:icon.sparkles class="size-5" />
                                    <span x-text="busy ? 'กำลังสรุป…' : 'ขอคำแนะนำจาก AI'">ขอคำแนะนำจาก AI</span>
                                </button>
                            </div>
                        </template>
                        <div aria-live="polite">
                            <p x-show="error" x-cloak x-text="error"></p>
                            <div x-show="answer" x-cloak class="grid gap-2 rounded-2xl bg-indigo-50 p-4 dark:bg-indigo-950/50">
                                <strong class="flex items-center gap-2 text-sm text-indigo-800 dark:text-indigo-200"><flux:icon.sparkles class="size-5" /><span x-text="answer?.source === 'cached' ? 'คำแนะนำจาก AI ที่บันทึกไว้' : 'คำแนะนำจาก AI'"></span></strong>
                                <p x-text="answer?.insight"></p>
                                <p x-text="answer?.tip"></p>
                                <p class="text-xs!">AI อาจคลาดเคลื่อน ใช้เป็นแนวคิดในการจัดกิจวัตรเท่านั้น</p>
                            </div>
                        </div>
                    </form>
                @else
                    <p class="text-xs!">ใช้ข้อมูลในระบบเพื่อแนะนำกิจวัตร ขณะนี้ AI ปิดอยู่หรือยังไม่พร้อมใช้งาน</p>
                @endif
            </section>

            <section class="project-card">
                <div class="flex items-center gap-2 text-brand-700 dark:text-brand-300">
                    <flux:icon.flag class="size-6" />
                    <h2>เป้าหมายรายวัน</h2>
                </div>
                <p>เป้าหมายปัจจุบัน {{ number_format($summary->goal) }} ก้าว</p>
                @if ($summary->suggestedGoal !== null)
                    <div class="rounded-2xl bg-brand-50 p-4 dark:bg-teal-950/60">
                        <p class="text-brand-800! dark:text-brand-200!">เป้าหมายที่แนะนำ</p>
                        <strong class="text-2xl tabular-nums text-brand-800 dark:text-brand-200">{{ number_format($summary->suggestedGoal) }} ก้าว</strong>
                    </div>
                    <p>ใช้ค่ามัธยฐานของก้าวที่ยืนยันใน 7 วันล่าสุด ปัดเป็นหลักร้อย การเปลี่ยนเป้าหมายไม่มีผลต่อคะแนน</p>
                    @if ($summary->suggestedGoal === $summary->goal)
                        <p class="font-semibold">เป้าหมายปัจจุบันตรงกับที่แนะนำแล้ว</p>
                    @else
                        @can('profile.manage')
                            <form method="POST" action="{{ route('coach.goal') }}">
                                @csrf
                                <input type="hidden" name="previous" value="{{ $summary->goal }}">
                                <input type="hidden" name="goal" value="{{ $summary->suggestedGoal }}">
                                <button class="project-button w-full" type="submit">ใช้เป้าหมาย {{ number_format($summary->suggestedGoal) }} ก้าวต่อวัน</button>
                            </form>
                        @endcan
                    @endif
                @else
                    <p>ระบบจะแนะนำเมื่อมีข้อมูลยืนยันอย่างน้อย 3 วันใน 7 วันล่าสุด และค่ามัธยฐานมากกว่าศูนย์</p>
                @endif
            </section>
        </div>

        @if ($recommendations)
            <section class="grid gap-3">
                <h2 class="text-lg font-bold">กิจกรรมและภารกิจที่แนะนำ</h2>
                <div class="grid gap-4 sm:grid-cols-2">
                    @foreach ($recommendations as $item)
                        <a class="project-card hover:ring-brand-400" href="{{ $item['url'] }}">
                            <div class="flex items-center justify-between gap-3">
                                <span class="project-tag">{{ $item['kind'] === 'activity' ? 'กิจกรรม' : 'ภารกิจ' }}</span>
                                <flux:icon.arrow-right class="size-5 text-brand-600" />
                            </div>
                            <h3>{{ $item['name'] }}</h3>
                            <p>{{ $item['reason'] }}</p>
                        </a>
                    @endforeach
                </div>
            </section>
        @endif
    </div>
</x-layouts::app>
