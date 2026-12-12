<?php

use App\Models\User;
use App\Models\WalkingSession;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('นับก้าวสด')] class extends Component {
    public function mount(): void
    {
        Gate::authorize('steps.submit');
    }

    /** @return Collection<int, WalkingSession> */
    #[Computed]
    public function sessions(): Collection
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 401);

        return WalkingSession::query()
            ->whereBelongsTo($user)
            ->latest('started_at')
            ->limit(8)
            ->get();
    }

    public function formatDuration(int $seconds): string
    {
        return sprintf(
            '%02d:%02d:%02d',
            intdiv($seconds, 3600),
            intdiv($seconds % 3600, 60),
            $seconds % 60,
        );
    }
}; ?>

@php
    $walkingOptions = [
        'syncUrl' => route('steps.walking-sessions.store', absolute: false),
        'ownerKey' => hash_hmac('sha256', (string) auth()->id(), (string) config('app.key')),
        'strideMeters' => (float) config('wellpoint.walking.stride_meters'),
        'caloriesPerStep' => (float) config('wellpoint.walking.calories_per_step'),
        'detector' => [
            'algorithmVersion' => config('wellpoint.walking.detector.algorithm_version'),
            'threshold' => (float) config('wellpoint.walking.detector.threshold'),
            'resetThreshold' => (float) config('wellpoint.walking.detector.reset_threshold'),
            'minimumStepIntervalMs' => (int) config('wellpoint.walking.detector.minimum_step_interval_ms'),
            'gravityAlpha' => (float) config('wellpoint.walking.detector.gravity_alpha'),
            'smoothingAlpha' => (float) config('wellpoint.walking.detector.smoothing_alpha'),
        ],
    ];
@endphp

<div class="mx-auto flex w-full max-w-6xl flex-col gap-5">
    <header class="flex flex-wrap items-center justify-between gap-x-4">
        <h1 class="health-title">นับก้าวสด</h1>
        <a href="{{ route('steps.evidence') }}" wire:navigate class="project-link"><flux:icon.arrow-up-tray class="size-5" />ส่งหลักฐาน</a>
        <p class="mt-1 w-full text-sm leading-6 text-slate-500 dark:text-slate-400">เริ่มเดินด้วยมือถือของคุณ เปิดหน้าจอนี้ไว้เพื่อให้เซนเซอร์นับก้าวระหว่างเดิน</p>
    </header>

    <section
        wire:ignore
        x-data="walkingCounter(@js($walkingOptions), $wire)"
        class="grid gap-5 lg:grid-cols-[minmax(0,1.35fr)_minmax(18rem,0.65fr)]"
    >
        <article class="health-card flex flex-col justify-between">
            <div class="flex items-center justify-between gap-3">
                <div class="health-heading text-brand-700 dark:text-brand-300">
                    <flux:icon.footprints class="size-5" />
                    <span x-text="stateLabel">พร้อมเริ่ม</span>
                </div>
                <div class="inline-flex items-center gap-2 text-xs text-slate-500 dark:text-slate-400">
                    <span class="size-2 rounded-full" x-bind:class="online ? 'bg-brand-500' : 'bg-amber-400'"></span>
                    <span x-text="online ? 'ออนไลน์' : 'ออฟไลน์'">ออนไลน์</span>
                </div>
            </div>

            <div class="relative mx-auto my-5 grid aspect-square w-full max-w-60 place-items-center sm:max-w-72">
                <svg class="absolute inset-0 size-full -rotate-90" viewBox="0 0 200 200" fill="none" stroke-width="13" aria-hidden="true">
                    <circle cx="100" cy="100" r="92" class="stroke-brand-100 dark:stroke-brand-900" />
                    <circle cx="100" cy="100" r="92" class="stroke-brand-500" stroke-linecap="round" pathLength="100"
                        stroke-dasharray="0 100" x-bind:stroke-dasharray="Math.min(100, steps * 100 / {{ max(1, auth()->user()->daily_step_goal) }}) + ' 100'" />
                </svg>
                <div class="text-center">
                    <p class="text-sm font-semibold text-brand-700 dark:text-brand-300">ก้าวโดยประมาณ</p>
                    <p class="mt-2 text-5xl leading-none font-bold tracking-tight tabular-nums sm:text-6xl" x-text="steps.toLocaleString('th-TH')">0</p>
                    <p class="mt-2 text-xs text-slate-500 dark:text-slate-400">เทียบเป้ารายวัน {{ number_format(auth()->user()->daily_step_goal) }}</p>
                    <div class="mx-auto mt-4 h-1.5 w-24 overflow-hidden rounded-full bg-amber-100 dark:bg-amber-950">
                        <div class="h-full rounded-full bg-amber-400 transition-all" x-bind:style="`width: ${signalStrength}%`"></div>
                    </div>
                    <p class="mt-2 text-[.68rem] text-slate-500 dark:text-slate-400">สัญญาณการเคลื่อนไหว</p>
                </div>
            </div>

            <dl class="grid grid-cols-3 divide-x divide-slate-200 py-2 text-center tabular-nums dark:divide-slate-700">
                <div>
                    <dt class="text-xs font-semibold text-brand-700 dark:text-brand-300">เวลาเดิน</dt>
                    <dd class="mt-1 text-sm font-bold sm:text-lg" x-text="formattedDuration">00:00:00</dd>
                </div>
                <div>
                    <dt class="text-xs font-semibold text-sky-700 dark:text-sky-300">ระยะทาง</dt>
                    <dd class="mt-1 text-sm font-bold sm:text-lg"><span x-text="distanceKilometers">0.00</span> กม.</dd>
                </div>
                <div>
                    <dt class="text-xs font-semibold text-orange-600 dark:text-orange-300">พลังงาน</dt>
                    <dd class="mt-1 text-sm font-bold sm:text-lg"><span x-text="estimatedCalories">0.0</span> kcal</dd>
                </div>
            </dl>

            <div class="mt-5 grid gap-2 sm:grid-cols-2">
                <button
                    x-show="['idle', 'completed'].includes(state)"
                    x-on:click="start"
                    x-bind:disabled="!secureContext || !motionSupported"
                    type="button"
                    class="project-button col-span-full min-h-13 text-base"
                >
                    <flux:icon.footprints class="size-5" />
                    เริ่มเดิน
                </button>
                <button x-show="state === 'running'" x-on:click="pause(false)" type="button" class="project-button min-h-13">พักชั่วคราว</button>
                <button x-show="state === 'paused'" x-on:click="resume" type="button" class="project-button min-h-13">เดินต่อ</button>
                <button x-show="['running', 'paused'].includes(state)" x-on:click="stop" type="button" class="flex min-h-13 items-center justify-center rounded-2xl bg-red-500/90 px-5 font-semibold text-white ring-1 ring-red-300/30 transition hover:bg-red-500 active:scale-[0.98]">หยุดและบันทึก</button>
                <button x-show="state === 'requesting' || state === 'saving'" disabled type="button" class="project-button col-span-full min-h-13">
                    <span class="size-4 animate-spin rounded-full border-2 border-white/30 border-t-white motion-reduce:animate-none"></span>
                    <span x-text="state === 'requesting' ? 'กำลังขอสิทธิ์เซนเซอร์...' : 'กำลังบันทึกเซสชัน...'">กำลังดำเนินการ...</span>
                </button>
            </div>

            <div class="mt-4 text-center text-sm leading-6 text-slate-500 dark:text-slate-400">
                <p x-text="statusMessage">พร้อมตรวจสอบเซนเซอร์บนอุปกรณ์ของคุณ</p>
                <p x-show="errorMessage" x-text="errorMessage" role="alert" class="mt-2 font-semibold text-amber-800 dark:text-amber-200"></p>
            </div>
        </article>

        <aside class="flex flex-col gap-4">
            <article class="health-card">
                <div class="flex items-center gap-3">
                    <span class="flex size-11 items-center justify-center rounded-2xl bg-brand-50 text-brand-700 dark:bg-brand-950 dark:text-brand-300"><flux:icon.smartphone class="size-5" /></span>
                    <div>
                        <h2 class="mt-0.5 font-bold">ความพร้อมของอุปกรณ์</h2>
                    </div>
                </div>

                <dl class="mt-5 grid gap-2 text-sm">
                    <div class="flex items-center justify-between gap-3 rounded-2xl bg-slate-50 px-3 py-2.5 dark:bg-slate-950/60">
                        <dt class="text-slate-500 dark:text-slate-400">การเชื่อมต่อปลอดภัย</dt>
                        <dd class="font-semibold" x-bind:class="secureContext ? 'text-emerald-600 dark:text-emerald-400' : 'text-red-600 dark:text-red-400'" x-text="secureContext ? 'พร้อม' : 'ต้องใช้ HTTPS'">กำลังตรวจ</dd>
                    </div>
                    <div class="flex items-center justify-between gap-3 rounded-2xl bg-slate-50 px-3 py-2.5 dark:bg-slate-950/60">
                        <dt class="text-slate-500 dark:text-slate-400">Motion Sensor</dt>
                        <dd class="font-semibold" x-bind:class="motionSupported ? 'text-emerald-600 dark:text-emerald-400' : 'text-red-600 dark:text-red-400'" x-text="motionSupported ? 'รองรับ' : 'ไม่รองรับ'">กำลังตรวจ</dd>
                    </div>
                    <div class="flex items-center justify-between gap-3 rounded-2xl bg-slate-50 px-3 py-2.5 dark:bg-slate-950/60">
                        <dt class="text-slate-500 dark:text-slate-400">สิทธิ์เซนเซอร์</dt>
                        <dd class="font-semibold text-slate-700 dark:text-slate-200" x-text="permissionState === 'granted' ? 'อนุญาตแล้ว' : (permissionState === 'denied' ? 'ถูกปฏิเสธ' : (permissionState === 'not_required' ? 'พร้อมใช้' : 'ขอเมื่อเริ่ม'))">กำลังตรวจ</dd>
                    </div>
                    <div class="flex items-center justify-between gap-3 rounded-2xl bg-slate-50 px-3 py-2.5 dark:bg-slate-950/60">
                        <dt class="text-slate-500 dark:text-slate-400">Offline Storage</dt>
                        <dd class="font-semibold" x-bind:class="indexedDbSupported ? 'text-emerald-600 dark:text-emerald-400' : 'text-amber-600 dark:text-amber-400'" x-text="indexedDbSupported ? 'พร้อม' : 'ไม่รองรับ'">กำลังตรวจ</dd>
                    </div>
                </dl>
            </article>

            <article class="health-card bg-amber-50 dark:bg-amber-950/35">
                <div class="flex items-start gap-3">
                    <flux:icon.info class="mt-0.5 size-5 shrink-0 text-amber-700 dark:text-amber-300" />
                    <div>
                        <h2 class="font-bold text-amber-950 dark:text-amber-100">ข้อมูลเป็นค่าประมาณ</h2>
                        <p class="mt-2 text-sm leading-6 text-amber-900/75 dark:text-amber-200/75">ก้าว ระยะทาง และพลังงานจากเซนเซอร์อาจคลาดเคลื่อน และยังไม่ใช้รับ WellPoint อัตโนมัติ หากต้องการรับคะแนนให้ส่งหลักฐานจากแอปสุขภาพ</p>
                    </div>
                </div>
            </article>

            <article class="health-card">
                <div class="flex items-center justify-between gap-3">
                    <div>
                        <p class="text-sm text-slate-500 dark:text-slate-400">รอซิงก์จากเครื่องนี้</p>
                        <p class="mt-1 text-3xl font-bold tabular-nums" x-text="pendingCount">0</p>
                    </div>
                    <span class="grid size-11 place-items-center rounded-2xl bg-brand-50 dark:bg-brand-950"><flux:icon.activity class="size-5 text-brand-700 dark:text-brand-300" /></span>
                </div>
                <button x-on:click="flushPendingSessions" x-bind:disabled="syncing || pendingCount === 0" type="button" class="project-button mt-4 w-full">
                    <span x-text="syncing ? 'กำลังซิงก์...' : 'ซิงก์ตอนนี้'">ซิงก์ตอนนี้</span>
                </button>
            </article>
        </aside>
    </section>

    <section class="health-card">
        <div class="flex items-center justify-between gap-4">
            <div>
                <h2 class="mt-1 text-xl font-bold">เซสชันล่าสุด</h2>
            </div>
            <span class="rounded-full bg-slate-100 px-3 py-1.5 text-xs font-semibold text-slate-600 dark:bg-slate-800 dark:text-slate-300">ค่าประมาณทั้งหมด</span>
        </div>

        @if ($this->sessions->isEmpty())
            <div class="mt-5 rounded-3xl bg-slate-50 px-5 py-10 text-center ring-1 ring-inset ring-slate-200 dark:bg-slate-950/50 dark:ring-slate-800">
                <div class="mx-auto flex size-12 items-center justify-center rounded-2xl bg-white text-slate-400 shadow-sm dark:bg-slate-900"><flux:icon.footprints class="size-6" /></div>
                <p class="mt-4 font-semibold">ยังไม่มี Walking Session</p>
                <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">กด “เริ่มเดิน” และอนุญาตเซนเซอร์เพื่อเริ่มบันทึก</p>
            </div>
        @else
            <div class="mt-5 grid gap-3 md:grid-cols-2">
                @foreach ($this->sessions as $session)
                    <article class="flex items-center gap-3 rounded-2xl bg-slate-50 p-3 ring-1 ring-inset ring-slate-200 dark:bg-slate-950/50 dark:ring-slate-800" wire:key="walking-session-{{ $session->id }}">
                        <span class="flex size-11 shrink-0 items-center justify-center rounded-2xl bg-brand-50 text-brand-700 dark:bg-brand-950 dark:text-brand-300"><flux:icon.footprints class="size-5" /></span>
                        <div class="min-w-0 flex-1">
                            <p class="font-semibold tabular-nums">{{ number_format($session->estimated_steps) }} ก้าว</p>
                            <p class="truncate text-xs text-slate-500 dark:text-slate-400">{{ $session->started_at->timezone((string) config('wellpoint.display_timezone'))->locale('th')->translatedFormat('j M Y H:i') }} · {{ $this->formatDuration($session->active_seconds) }}</p>
                        </div>
                        <flux:badge color="green" size="sm">ซิงก์แล้ว</flux:badge>
                    </article>
                @endforeach
            </div>
        @endif
    </section>
</div>
