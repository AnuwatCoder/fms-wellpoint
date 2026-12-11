<?php

use App\Models\User;
use App\Services\DashboardMetrics;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('หน้าหลัก')] class extends Component {
    /** @return array<string, mixed> */
    #[Computed]
    public function metrics(): array
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 401);

        return app(DashboardMetrics::class)->forUser($user);
    }
}; ?>

@php
    $metrics = $this->metrics;
    $todayLabel = now((string) config('wellpoint.display_timezone'))->locale('th')->translatedFormat('l j F');
@endphp

<div class="mx-auto flex w-full max-w-7xl flex-col gap-4 pb-28 sm:gap-6 lg:pb-2">
    <header class="flex items-center justify-between gap-4 px-1 sm:px-0">
        <div class="min-w-0">
            <p class="text-xs font-semibold uppercase tracking-[0.16em] text-brand-700 dark:text-brand-300">{{ $todayLabel }}</p>
            <h1 class="mt-1 truncate text-xl font-bold tracking-tight text-slate-950 sm:text-2xl dark:text-white">สวัสดี {{ auth()->user()->name }}</h1>
        </div>
        <div class="flex size-11 shrink-0 items-center justify-center rounded-2xl bg-white shadow-sm ring-1 ring-slate-200 dark:bg-slate-900 dark:ring-slate-800">
            <flux:icon.heart-pulse class="size-5 text-brand-600 dark:text-brand-300" />
        </div>
    </header>

    <section class="relative isolate overflow-hidden rounded-[2rem] bg-linear-to-br from-brand-700 via-brand-700 to-brand-950 p-5 text-white shadow-[0_22px_55px_-25px_rgba(15,118,110,0.75)] sm:p-7">
        <div aria-hidden="true" class="absolute -right-16 -top-20 -z-10 size-64 rounded-full bg-white/10 blur-2xl"></div>
        <div aria-hidden="true" class="absolute -bottom-24 -left-12 -z-10 size-56 rounded-full border-[38px] border-white/5"></div>

        <div class="grid grid-cols-[1fr_auto] items-center gap-4 sm:gap-8">
            <div class="min-w-0">
                <div class="inline-flex items-center gap-2 rounded-full bg-white/10 px-3 py-1 text-xs font-medium text-brand-50 ring-1 ring-white/10">
                    <span class="size-1.5 rounded-full bg-amber-300"></span>
                    สุขภาพของฉันวันนี้
                </div>
                <div class="mt-5 flex flex-wrap items-end gap-x-2 gap-y-1">
                    <span class="text-4xl font-bold leading-none tabular-nums tracking-tight sm:text-6xl">{{ number_format($metrics['todaySteps']) }}</span>
                    <span class="pb-0.5 text-sm text-brand-100 sm:pb-1">ก้าว</span>
                </div>
                <p class="mt-2 text-xs text-brand-100 sm:text-sm">เป้าหมาย {{ number_format($metrics['dailyGoal']) }} ก้าว</p>
            </div>

            <div
                class="grid size-24 shrink-0 place-items-center rounded-full p-2 sm:size-32 sm:p-2.5"
                style="background: conic-gradient(#fde047 {{ $metrics['goalPercent'] }}%, rgba(255,255,255,.14) 0)"
                aria-label="ความคืบหน้า {{ $metrics['goalPercent'] }} เปอร์เซ็นต์"
            >
                <div class="grid size-full place-items-center rounded-full bg-brand-800/95 text-center shadow-inner backdrop-blur">
                    <div>
                        <p class="text-xl font-bold tabular-nums sm:text-3xl">{{ $metrics['goalPercent'] }}%</p>
                        <p class="text-[10px] text-brand-100 sm:text-xs">เป้าหมาย</p>
                    </div>
                </div>
            </div>
        </div>

        <div class="mt-6 grid grid-cols-2 gap-2 rounded-2xl bg-black/10 p-1.5 ring-1 ring-white/10 sm:max-w-2xl sm:grid-cols-[1fr_auto_auto] sm:items-center">
            <div class="col-span-2 min-w-0 px-2 py-1 sm:col-span-1">
                <p class="truncate text-xs text-brand-100">อัปเดตจากข้อมูลที่ตรวจสอบแล้ว</p>
                <div class="mt-1.5 h-1.5 overflow-hidden rounded-full bg-black/20">
                    <div class="h-full rounded-full bg-amber-300 transition-all" style="width: {{ $metrics['goalPercent'] }}%"></div>
                </div>
            </div>
            @can('steps.submit')
                <flux:button :href="route('steps.walking')" wire:navigate variant="filled" icon="footprints" class="h-11 shrink-0 justify-center rounded-xl! bg-white! px-3! text-brand-800! hover:bg-brand-50! sm:px-4!">
                    เริ่มเดิน
                </flux:button>
                <flux:button :href="route('steps.evidence')" wire:navigate variant="ghost" icon="smartphone" class="h-11 shrink-0 justify-center rounded-xl! px-3! text-white! hover:bg-white/10! sm:px-4!">
                    ส่งหลักฐาน
                </flux:button>
            @endcan
        </div>
    </section>

    <section aria-label="สรุป WellPoint" class="-mx-3 flex snap-x gap-3 overflow-x-auto px-3 pb-1 [scrollbar-width:none] sm:mx-0 sm:grid sm:grid-cols-2 sm:px-0 lg:grid-cols-5 [&::-webkit-scrollbar]:hidden">
        <article class="min-w-[9.5rem] snap-start rounded-3xl bg-amber-50 p-4 ring-1 ring-amber-100 sm:min-w-0 dark:bg-amber-950/40 dark:ring-amber-900">
            <div class="flex size-9 items-center justify-center rounded-xl bg-amber-400 text-amber-950"><flux:icon.heart-pulse class="size-4" /></div>
            <p class="mt-4 text-xs font-medium text-amber-800 dark:text-amber-200">WellPoint วันนี้</p>
            <p class="mt-1 text-2xl font-bold tabular-nums text-amber-950 dark:text-white">{{ number_format($metrics['todayPoints']) }}</p>
            <p class="text-xs text-amber-700/70 dark:text-amber-300/70">คะแนน</p>
        </article>
        <article class="min-w-[9.5rem] snap-start rounded-3xl bg-white p-4 shadow-sm ring-1 ring-slate-200 sm:min-w-0 dark:bg-slate-900 dark:ring-slate-800">
            <div class="flex size-9 items-center justify-center rounded-xl bg-brand-50 text-brand-700 dark:bg-brand-950 dark:text-brand-300"><flux:icon.heart-pulse class="size-4" /></div>
            <p class="mt-4 text-xs font-medium text-slate-500 dark:text-slate-400">คะแนนใช้ได้</p>
            <p class="mt-1 text-2xl font-bold tabular-nums text-slate-950 dark:text-white">{{ number_format($metrics['availablePoints']) }}</p>
            <p class="text-xs text-slate-400">คะแนน</p>
        </article>
        <article class="min-w-[9.5rem] snap-start rounded-3xl bg-white p-4 shadow-sm ring-1 ring-slate-200 sm:min-w-0 dark:bg-slate-900 dark:ring-slate-800">
            <div class="flex size-9 items-center justify-center rounded-xl bg-sky-50 text-sky-700 dark:bg-sky-950 dark:text-sky-300"><flux:icon.activity class="size-4" /></div>
            <p class="mt-4 text-xs font-medium text-slate-500 dark:text-slate-400">สะสมทั้งหมด</p>
            <p class="mt-1 text-2xl font-bold tabular-nums text-slate-950 dark:text-white">{{ number_format($metrics['lifetimePoints']) }}</p>
            <p class="text-xs text-slate-400">คะแนน</p>
        </article>
        <article class="min-w-[9.5rem] snap-start rounded-3xl bg-white p-4 shadow-sm ring-1 ring-slate-200 sm:min-w-0 dark:bg-slate-900 dark:ring-slate-800">
            <div class="flex size-9 items-center justify-center rounded-xl bg-orange-50 text-orange-700 dark:bg-orange-950 dark:text-orange-300"><flux:icon.footprints class="size-4" /></div>
            <p class="mt-4 text-xs font-medium text-slate-500 dark:text-slate-400">ทำต่อเนื่อง</p>
            <p class="mt-1 text-2xl font-bold tabular-nums text-slate-950 dark:text-white">{{ number_format($metrics['streak']) }}</p>
            <p class="text-xs text-slate-400">วัน</p>
        </article>
        <article class="min-w-[9.5rem] snap-start rounded-3xl bg-white p-4 shadow-sm ring-1 ring-slate-200 sm:min-w-0 dark:bg-slate-900 dark:ring-slate-800">
            <div class="flex size-9 items-center justify-center rounded-xl bg-violet-50 text-violet-700 dark:bg-violet-950 dark:text-violet-300"><flux:icon.trophy class="size-4" /></div>
            <p class="mt-4 text-xs font-medium text-slate-500 dark:text-slate-400">อันดับ</p>
            <p class="mt-1 text-2xl font-bold tabular-nums text-slate-950 dark:text-white">{{ $metrics['rank'] ? '#'.number_format($metrics['rank']) : '—' }}</p>
            <p class="truncate text-xs text-slate-400">{{ $metrics['rank'] ? 'เฉพาะผู้เข้าร่วม' : 'ยังไม่เข้าร่วม' }}</p>
        </article>
    </section>

    <section class="grid gap-4 xl:grid-cols-[1.5fr_0.75fr] sm:gap-6">
        <article class="rounded-[2rem] bg-white p-4 shadow-sm ring-1 ring-slate-200 sm:p-6 dark:bg-slate-900 dark:ring-slate-800">
            <div class="flex items-center justify-between gap-4">
                <div>
                    <p class="text-xs font-semibold uppercase tracking-[0.14em] text-brand-700 dark:text-brand-300">30 วันล่าสุด</p>
                    <h2 class="mt-1 text-lg font-bold sm:text-xl">แนวโน้มจำนวนก้าว</h2>
                </div>
                <span class="rounded-full bg-brand-50 px-3 py-1.5 text-[11px] font-semibold text-brand-700 dark:bg-brand-950 dark:text-brand-300">ข้อมูลยืนยันแล้ว</span>
            </div>
            <div wire:ignore x-data="wellpointChart(@js($metrics['chart']['labels']), @js($metrics['chart']['values']))" class="mt-4 h-60 sm:h-72">
                <canvas x-ref="canvas" aria-label="กราฟจำนวนก้าว 30 วัน"></canvas>
            </div>
        </article>

        <aside class="grid grid-cols-2 gap-3 xl:grid-cols-1">
            <article class="rounded-3xl bg-white p-4 shadow-sm ring-1 ring-slate-200 sm:p-5 dark:bg-slate-900 dark:ring-slate-800">
                <div class="flex size-10 items-center justify-center rounded-2xl bg-amber-50 text-amber-700 dark:bg-amber-950 dark:text-amber-300"><flux:icon.shield-check class="size-5" /></div>
                <p class="mt-4 text-xs text-slate-500 dark:text-slate-400">รอตรวจสอบ</p>
                <p class="mt-1 text-3xl font-bold tabular-nums">{{ number_format($metrics['pendingEvidenceCount']) }}</p>
                <p class="mt-2 text-xs leading-5 text-slate-500 dark:text-slate-400">คำนวณแต้มหลังอนุมัติ</p>
            </article>

            <a href="{{ route('leaderboard') }}" wire:navigate class="group rounded-3xl bg-brand-950 p-4 text-white shadow-sm transition hover:-translate-y-0.5 hover:bg-brand-900 sm:p-5">
                <div class="flex size-10 items-center justify-center rounded-2xl bg-white/10"><flux:icon.trophy class="size-5 text-amber-300" /></div>
                <p class="mt-4 font-bold">อันดับสุขภาพ</p>
                <p class="mt-2 text-xs leading-5 text-brand-100/70">ดูอันดับของคุณและทีม</p>
                <span class="mt-3 inline-flex text-xs font-semibold text-brand-300">เปิด Leaderboard →</span>
            </a>

            @can('evidences.review')
                <flux:button :href="route('admin.evidences')" wire:navigate variant="outline" icon="shield-check" class="col-span-2 w-full justify-center xl:col-span-1">ศูนย์ตรวจสอบหลักฐาน</flux:button>
            @endcan
        </aside>
    </section>

    <section class="rounded-[2rem] bg-white p-4 shadow-sm ring-1 ring-slate-200 sm:p-6 dark:bg-slate-900 dark:ring-slate-800">
        <div class="flex items-center justify-between gap-4">
            <div>
                <p class="text-xs font-semibold uppercase tracking-[0.14em] text-brand-700 dark:text-brand-300">หลักฐานของฉัน</p>
                <h2 class="mt-1 text-lg font-bold sm:text-xl">รายการล่าสุด</h2>
            </div>
            @can('steps.submit')
                <flux:button :href="route('steps.evidence')" wire:navigate size="sm" variant="ghost">ดูทั้งหมด</flux:button>
            @endcan
        </div>

        @if ($metrics['latestEvidences']->isEmpty())
            <div class="mt-4 rounded-3xl bg-slate-50 px-5 py-9 text-center ring-1 ring-inset ring-slate-200 dark:bg-slate-950/50 dark:ring-slate-800">
                <div class="mx-auto flex size-12 items-center justify-center rounded-2xl bg-white text-slate-400 shadow-sm dark:bg-slate-900"><flux:icon.footprints class="size-6" /></div>
                <p class="mt-4 font-semibold">ยังไม่มีหลักฐานจำนวนก้าว</p>
                <p class="mx-auto mt-1 max-w-md text-sm leading-6 text-slate-500 dark:text-slate-400">ส่งภาพจากแอปสุขภาพ แล้วจำนวนก้าวที่อนุมัติจะปรากฏที่นี่</p>
            </div>
        @else
            <div class="mt-4 grid gap-2 sm:grid-cols-2 xl:grid-cols-3">
                @foreach ($metrics['latestEvidences'] as $evidence)
                    <div class="flex items-center gap-3 rounded-2xl bg-slate-50 p-3 ring-1 ring-inset ring-slate-200 dark:bg-slate-950/50 dark:ring-slate-800" wire:key="dashboard-evidence-{{ $evidence->id }}">
                        <div class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-white text-brand-700 shadow-sm dark:bg-slate-900 dark:text-brand-300"><flux:icon.footprints class="size-5" /></div>
                        <div class="min-w-0 flex-1">
                            <p class="truncate font-semibold">{{ number_format($evidence->confirmed_steps) }} ก้าว</p>
                            <p class="truncate text-xs text-slate-500 dark:text-slate-400">{{ $evidence->evidence_date->translatedFormat('j M Y') }}</p>
                        </div>
                        <flux:badge :color="match ($evidence->status->value) { 'approved' => 'green', 'rejected' => 'red', default => 'amber' }" size="sm">
                            {{ match ($evidence->status->value) { 'approved' => 'อนุมัติ', 'rejected' => 'ไม่ผ่าน', default => 'รอตรวจ' } }}
                        </flux:badge>
                    </div>
                @endforeach
            </div>
        @endif
    </section>
</div>
