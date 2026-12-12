<?php

use App\Models\User;
use App\Services\DashboardMetrics;
use App\Services\WalkingFeature;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('หน้าหลัก')] class extends Component {
    public bool $walkingEnabled = true;

    public function mount(WalkingFeature $walkingFeature): void
    {
        $this->walkingEnabled = $walkingFeature->isEnabled();
    }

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
    $summary = $metrics['walkingSummary'];
    $todayLabel = now(config('wellpoint.display_timezone'))->locale('th')->translatedFormat('l j F');
@endphp

<div class="mx-auto grid w-full max-w-6xl min-w-0 grid-cols-1 gap-4 sm:gap-5">
    @if (session('walking_unavailable'))
        <p role="alert" class="rounded-2xl bg-amber-100 p-4 text-sm font-semibold text-amber-950 dark:bg-amber-950 dark:text-amber-100">
            {{ session('walking_unavailable') }}
        </p>
    @endif

    <header class="mb-0.5 flex items-center justify-between gap-3">
        <div class="min-w-0">
            <p class="truncate text-sm font-medium text-slate-500 dark:text-slate-400">{{ $todayLabel }} · สวัสดี {{ auth()->user()->name }}</p>
            <h1 class="health-title mt-1">สรุปสุขภาพ</h1>
        </div>
        <a href="{{ route('notices.index') }}" aria-label="การแจ้งเตือน {{ $metrics['unread'] }} รายการใหม่" class="relative grid size-11 shrink-0 place-items-center rounded-full bg-white text-brand-700 transition hover:bg-brand-50 dark:bg-slate-900 dark:text-brand-300">
            <flux:icon.bell class="size-[1.4rem]" />
            @if ($metrics['unread'])
                <span class="absolute -top-1 -right-1 rounded-full bg-rose-600 px-1.5 text-xs font-bold text-white">{{ $metrics['unread'] }}</span>
            @endif
        </a>
    </header>

    <div class="grid min-w-0 grid-cols-1 gap-4 sm:gap-5 md:grid-cols-4">
        <section class="health-card flex flex-col justify-between gap-5 md:col-span-2">
            <div class="flex items-center justify-between gap-2">
                <h2 class="health-heading text-brand-700 dark:text-brand-300"><flux:icon.heart-pulse class="size-5" />สุขภาพของฉันวันนี้</h2>
                <span class="text-xs font-medium text-slate-500 dark:text-slate-400">{{ $metrics['goalPercent'] }}% ของเป้า</span>
            </div>
            <x-activity-rings :steps="$metrics['todaySteps']" :goal="$metrics['dailyGoal']" :goal-days="$summary->goalDays" :recorded-days="$summary->recordedMonth" />
            @can('steps.submit')
                <div class="grid grid-cols-2 gap-2.5">
                    @if ($walkingEnabled)
                        <a href="{{ route('steps.walking') }}" wire:navigate class="project-button px-2"><flux:icon.footprints class="size-5" />เริ่มเดิน</a>
                    @else
                        <span aria-disabled="true" class="inline-flex min-h-11 items-center justify-center gap-2 rounded-full bg-slate-200 px-2 text-sm font-bold text-slate-500 dark:bg-slate-800 dark:text-slate-400">
                            <flux:icon.footprints class="size-5" />ปิดโดยผู้ดูแล
                        </span>
                    @endif
                    <a href="{{ route('steps.evidence') }}" wire:navigate class="project-button bg-brand-50 px-2 text-brand-800 hover:bg-brand-100 dark:bg-teal-950 dark:text-brand-200 dark:hover:bg-brand-900">
                        <flux:icon.arrow-up-tray class="size-4.5" />ส่งหลักฐาน
                    </a>
                </div>
            @endcan
        </section>

        <section class="health-card flex flex-col gap-4 md:row-start-1 md:col-span-2 md:col-start-3" wire:ignore
            x-data="wellpointChart(@js($metrics['chart']['labels']), @js($metrics['chart']['values']), {{ $metrics['dailyGoal'] }})">
            <div class="flex flex-wrap items-center justify-between gap-1.5">
                <h2 class="health-heading text-brand-700 dark:text-brand-300"><flux:icon.footprints class="size-5" />แนวโน้มจำนวนก้าว</h2>
                <div role="group" aria-label="ช่วงเวลาของกราฟ" class="health-segments text-xs">
                    @foreach ([7, 30] as $period)
                        <button type="button" class="min-h-8! whitespace-nowrap" x-bind:aria-pressed="days === {{ $period }}" x-on:click="setDays({{ $period }})">{{ $period }} วัน</button>
                    @endforeach
                </div>
            </div>
            <div class="flex flex-wrap items-end justify-between gap-2">
                <div aria-live="polite">
                    <p class="text-xs text-slate-500 dark:text-slate-400">เฉลี่ยต่อวันที่มีข้อมูล</p>
                    <p class="mt-1 text-sm font-medium text-slate-500 dark:text-slate-400">
                        <strong class="text-3xl leading-none font-bold tracking-tight text-slate-950 tabular-nums dark:text-white" x-text="average">{{ $summary->weeklyAverage === null ? '—' : number_format($summary->weeklyAverage) }}</strong> ก้าว
                    </p>
                </div>
                <span class="mb-0.5 flex items-center gap-1.5 text-xs text-slate-500 dark:text-slate-400"><span class="w-4 border-t-2 border-dashed border-amber-400"></span>เป้า {{ number_format($metrics['dailyGoal']) }}</span>
            </div>
            <div class="relative h-36 grow sm:h-40">
                <canvas x-ref="canvas" role="img" x-bind:aria-label="'กราฟจำนวนก้าว ' + days + ' วัน เฉลี่ย ' + average + ' ก้าว'"></canvas>
                <p x-show="average === '—'" x-cloak class="pointer-events-none absolute inset-0 grid place-items-center text-sm text-slate-500 dark:text-slate-400">ยังไม่มีข้อมูลในช่วงนี้</p>
            </div>
            <ol class="sr-only" aria-label="ก้าวที่ยืนยันรายวัน">
                @foreach ($metrics['chart']['values'] as $i => $steps)
                    <li x-show="days >= {{ 30 - $i }}">{{ $metrics['chart']['labels'][$i] }} {{ $steps === null ? 'ไม่มีข้อมูล' : number_format($steps).' ก้าว' }}</li>
                @endforeach
            </ol>
            @can('dashboard.view')
                <a href="{{ route('coach.index') }}" class="group flex items-center gap-2.5 border-t border-slate-100 pt-3 text-sm dark:border-slate-800">
                    <flux:icon.sparkles class="size-5 shrink-0 text-brand-600 dark:text-brand-300" />
                    <div class="min-w-0 flex-1">
                        <span class="font-semibold text-brand-700 dark:text-brand-300">ผู้ช่วยการเดิน · 7 วันล่าสุด</span>
                        <p class="mt-0.5 text-xs leading-5 text-slate-600 dark:text-slate-300">{{ $summary->insight() }}</p>
                    </div>
                    <flux:icon.chevron-right class="size-4 shrink-0 text-slate-400 transition-transform group-hover:translate-x-1" />
                </a>
            @endcan
        </section>

        <section aria-label="ไฮไลต์" class="row-start-2 grid min-w-0 grid-cols-2 gap-3 sm:gap-5 md:col-span-2">
            <article class="health-card flex flex-col justify-between gap-2 p-4 max-[370px]:px-3 sm:p-5">
                <h2 class="flex items-center gap-1.5 text-sm font-bold max-[370px]:gap-1 max-[370px]:text-xs text-amber-700 dark:text-amber-300"><flux:icon.bolt class="size-4.5" />WellPoint วันนี้</h2>
                <p class="text-sm text-slate-500 dark:text-slate-400"><strong class="me-1 text-3xl font-bold tracking-tight text-slate-950 tabular-nums dark:text-white">{{ number_format($metrics['todayPoints']) }}</strong> คะแนน</p>
                <p class="text-xs text-slate-500 dark:text-slate-400">สะสมทั้งหมด {{ number_format($metrics['lifetimePoints']) }}</p>
            </article>
            <article class="health-card flex flex-col justify-between gap-2 p-4 max-[370px]:px-3 sm:p-5">
                <h2 class="flex items-center gap-1.5 text-sm font-bold max-[370px]:gap-1 max-[370px]:text-xs text-orange-600 dark:text-orange-300"><flux:icon.activity class="size-4.5" />เดินต่อเนื่อง</h2>
                <p class="text-sm text-slate-500 dark:text-slate-400"><strong class="me-1 text-3xl font-bold tracking-tight text-slate-950 tabular-nums dark:text-white">{{ number_format($metrics['streak']) }}</strong> วัน</p>
                <div class="flex items-center gap-1 max-[370px]:gap-0.5" aria-label="วันที่เดินในสัปดาห์ล่าสุด">
                    @foreach ($summary->week as $steps)
                        <div @class(['grid size-4 place-items-center rounded-full', 'bg-orange-400 text-white' => $steps > 0, 'bg-slate-100 dark:bg-slate-800' => ! $steps])>
                            @if ($steps > 0)<flux:icon.check class="size-3" />@endif
                        </div>
                    @endforeach
                </div>
            </article>
        </section>
        @include('project.links')
    </div>

    <div class="grid min-w-0 grid-cols-1 gap-5 md:grid-cols-2">
        <section class="min-w-0">
            <h2 class="mb-2.5 text-xl font-bold">WellPoint ของฉัน</h2>
            <div class="health-card py-0!">
                @foreach ([
                    ['gift', 'คะแนนใช้ได้', number_format($metrics['availablePoints']).' คะแนน', 'rewards.index', 'rewards.view', 'bg-brand-600'],
                    ['trophy', 'อันดับสุขภาพ', $metrics['rank'] ? '#'.number_format($metrics['rank']) : 'ยังไม่เข้าร่วม', 'leaderboard', 'leaderboard.view', 'bg-amber-500'],
                    ['clock', 'รอตรวจสอบ', number_format($metrics['pendingEvidenceCount']).' รายการ', 'steps.evidence', 'steps.submit', 'bg-sky-500'],
                ] as [$icon, $label, $value, $route, $permission, $color])
                    <a @can($permission) href="{{ route($route) }}" @endcan class="flex min-h-16 items-center gap-3 border-b border-slate-100 text-sm last:border-0 dark:border-slate-800">
                        <span class="grid size-8 shrink-0 place-items-center rounded-[.6rem] text-white {{ $color }}"><flux:icon :name="$icon" class="size-5" /></span>
                        <span class="grow font-semibold">{{ $label }}</span>
                        <span class="text-right text-slate-500 tabular-nums dark:text-slate-400">{{ $value }}</span>
                        @can($permission)<flux:icon.chevron-right class="size-4 text-slate-400" />@endcan
                    </a>
                @endforeach
            </div>
            @can('evidences.review')
                <x-admin-shortcut :href="route('admin.evidences')" wire:navigate class="mt-3">ตรวจหลักฐานจำนวนก้าว</x-admin-shortcut>
            @endcan
        </section>

        <section class="min-w-0">
            <div class="mb-2.5 flex items-center justify-between gap-2">
                <h2 class="text-xl font-bold">หลักฐานล่าสุด</h2>
                @can('steps.submit')
                    <a href="{{ route('steps.evidence') }}" wire:navigate class="text-sm font-semibold text-brand-700 dark:text-brand-300">ดูทั้งหมด</a>
                @endcan
            </div>
            <div class="health-card py-0!">
                @forelse ($metrics['latestEvidences'] as $evidence)
                    <div class="flex min-h-16 items-center gap-3 border-b border-slate-100 py-2 last:border-0 dark:border-slate-800" wire:key="dashboard-evidence-{{ $evidence->id }}">
                        <flux:icon.footprints class="size-5 text-brand-600 dark:text-brand-300" />
                        <div class="min-w-0 flex-1">
                            <p class="font-semibold tabular-nums">{{ number_format($evidence->confirmed_steps) }} ก้าว</p>
                            <p class="text-xs text-slate-500 dark:text-slate-400">{{ $evidence->evidence_date->locale('th')->translatedFormat('j M Y') }}</p>
                        </div>
                        <flux:badge :color="match ($evidence->status->value) { 'approved' => 'green', 'rejected' => 'red', default => 'amber' }" size="sm">
                            {{ match ($evidence->status->value) { 'approved' => 'อนุมัติ', 'rejected' => 'ไม่ผ่าน', default => 'รอตรวจ' } }}
                        </flux:badge>
                    </div>
                @empty
                    <div class="py-8 text-center">
                        <flux:icon.footprints class="mx-auto mb-3 size-7 text-brand-600" />
                        <p class="font-semibold">ยังไม่มีหลักฐานจำนวนก้าว</p>
                        <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">ส่งภาพจากแอปสุขภาพเพื่อให้ผู้ดูแลตรวจสอบ</p>
                    </div>
                @endforelse
            </div>
        </section>
    </div>
</div>
