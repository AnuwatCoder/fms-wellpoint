<?php

use App\Models\User;
use App\Services\LeaderboardService;
use Flux\Flux;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('อันดับ WellPoint')] class extends Component {
    public string $mode = 'individuals';
    public bool $optIn = false;
    public bool $showRealName = false;

    public function mount(): void
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 401);
        $profile = $user->profile()->first();
        $this->optIn = $profile?->leaderboard_opt_in ?? false;
        $this->showRealName = $profile?->show_real_name_on_leaderboard ?? false;
    }

    public function setMode(string $mode): void
    {
        abort_unless(in_array($mode, ['individuals', 'departments'], true), 422);
        $this->mode = $mode;
        unset($this->rows);
    }

    public function savePrivacy(LeaderboardService $leaderboard): void
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 401);
        $leaderboard->updatePrivacy($user, $this->optIn, $this->showRealName);
        $this->showRealName = $this->optIn && $this->showRealName;
        unset($this->rows);
        Flux::toast(variant: 'success', text: 'บันทึกการตั้งค่าอันดับแล้ว');
    }

    /** @return Collection<int, object> */
    #[Computed]
    public function rows(): Collection
    {
        $leaderboard = app(LeaderboardService::class);

        return $this->mode === 'departments'
            ? $leaderboard->departments()
            : $leaderboard->individuals();
    }
}; ?>

<div class="mx-auto w-full max-w-6xl pb-28 lg:pb-4">
        <section class="relative isolate overflow-hidden rounded-[2rem] bg-linear-to-br from-brand-700 via-brand-800 to-slate-950 px-5 py-7 text-white shadow-[0_24px_60px_-28px_rgba(15,118,110,0.8)] sm:px-8 sm:py-9">
            <div aria-hidden="true" class="absolute -right-20 -top-28 -z-10 size-80 rounded-full bg-brand-300/20 blur-2xl"></div>
            <div aria-hidden="true" class="absolute -bottom-16 right-20 -z-10 size-40 rounded-full border-[28px] border-white/5"></div>
            <div class="relative max-w-2xl">
                <div class="flex items-center gap-3">
                    <div class="flex size-12 items-center justify-center rounded-2xl bg-white/12 shadow-inner ring-1 ring-white/15"><flux:icon.trophy class="size-7 text-amber-300" /></div>
                    <p class="text-xs font-semibold uppercase tracking-[0.15em] text-brand-100">WELLPOINT LEADERBOARD</p>
                </div>
                <h1 class="mt-5 text-3xl font-bold tracking-tight sm:text-4xl">ก้าวไปด้วยกันทั้งองค์กร</h1>
                <p class="mt-3 max-w-xl text-sm leading-7 text-brand-50/75 sm:text-base">แสดงเฉพาะสมาชิกที่เลือกเข้าร่วม และใช้คะแนนจากหลักฐานที่ผ่านการตรวจสอบแล้ว</p>
                <div class="mt-5 flex flex-wrap gap-2 text-xs font-medium text-white/85">
                    <span class="rounded-full bg-white/10 px-3 py-1.5 ring-1 ring-white/10">คะแนนตรวจสอบแล้ว</span>
                    <span class="rounded-full bg-white/10 px-3 py-1.5 ring-1 ring-white/10">ควบคุมความเป็นส่วนตัวได้</span>
                </div>
            </div>
        </section>

        <div class="mt-6 grid gap-6 lg:grid-cols-[1fr_20rem]">
            <section class="rounded-[2rem] bg-white p-4 shadow-sm ring-1 ring-slate-200 sm:p-6 dark:bg-slate-900 dark:ring-slate-800">
                <div class="flex gap-2 rounded-2xl bg-slate-100 p-1.5 dark:bg-slate-800">
                    <button type="button" wire:click="setMode('individuals')" wire:loading.attr="disabled" aria-pressed="{{ $mode === 'individuals' ? 'true' : 'false' }}" @class(['min-h-11 flex-1 rounded-xl px-3 py-2.5 text-sm font-semibold transition disabled:opacity-60', 'bg-white text-brand-700 shadow-sm dark:bg-slate-900 dark:text-brand-300' => $mode === 'individuals', 'text-slate-500 hover:text-slate-900 dark:text-slate-400 dark:hover:text-white' => $mode !== 'individuals'])>รายบุคคล</button>
                    <button type="button" wire:click="setMode('departments')" wire:loading.attr="disabled" aria-pressed="{{ $mode === 'departments' ? 'true' : 'false' }}" @class(['min-h-11 flex-1 rounded-xl px-3 py-2.5 text-sm font-semibold transition disabled:opacity-60', 'bg-white text-brand-700 shadow-sm dark:bg-slate-900 dark:text-brand-300' => $mode === 'departments', 'text-slate-500 hover:text-slate-900 dark:text-slate-400 dark:hover:text-white' => $mode !== 'departments'])>รายหน่วยงาน</button>
                </div>

                @if ($this->rows->isEmpty())
                    <div class="mt-6 rounded-2xl border border-dashed border-slate-300 px-5 py-12 text-center dark:border-slate-700">
                        <flux:icon.trophy class="mx-auto size-9 text-slate-400" />
                        <p class="mt-3 font-medium">ยังไม่มีข้อมูลอันดับ</p>
                        <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">อันดับจะเริ่มแสดงเมื่อสมาชิกเลือกเข้าร่วมและมี WellPoint</p>
                    </div>
                @else
                    <ol class="mt-5 grid gap-2.5">
                        @foreach ($this->rows as $row)
                            <li @class(['flex items-center gap-3 rounded-2xl p-3 ring-1 ring-inset transition sm:gap-4 sm:p-4', 'bg-linear-to-r from-amber-50 to-white ring-amber-200 shadow-sm dark:from-amber-950/35 dark:to-slate-900 dark:ring-amber-900' => $row->rank === 1, 'bg-slate-50 ring-slate-200 hover:bg-white hover:shadow-sm dark:bg-slate-950/50 dark:ring-slate-800 dark:hover:bg-slate-950' => $row->rank !== 1]) wire:key="rank-{{ $mode }}-{{ $row->rank }}">
                                <div @class(['flex size-11 shrink-0 items-center justify-center rounded-2xl font-bold tabular-nums', 'bg-amber-400 text-amber-950 shadow-sm shadow-amber-500/25' => $row->rank === 1, 'bg-slate-200/80 text-slate-600 dark:bg-slate-800 dark:text-slate-300' => $row->rank !== 1])>#{{ $row->rank }}</div>
                                <div class="min-w-0 flex-1">
                                    <p class="truncate font-semibold">{{ $mode === 'departments' ? $row->name : $row->display_name }}</p>
                                    <p class="truncate text-sm text-slate-500 dark:text-slate-400">{{ $mode === 'departments' ? number_format($row->members).' สมาชิกที่เข้าร่วม' : ($row->department_name ?: 'ไม่ระบุหน่วยงาน') }}</p>
                                </div>
                                <div class="text-right">
                                    <p class="text-lg font-bold tabular-nums text-brand-700 dark:text-brand-300">{{ number_format($row->points) }}</p>
                                    <p class="text-xs text-slate-500">WellPoint</p>
                                </div>
                            </li>
                        @endforeach
                    </ol>
                @endif
            </section>

            <aside class="h-fit rounded-[2rem] bg-white p-5 shadow-sm ring-1 ring-slate-200 lg:sticky lg:top-24 dark:bg-slate-900 dark:ring-slate-800">
                <div class="flex size-12 items-center justify-center rounded-2xl bg-brand-50 text-brand-700 ring-1 ring-brand-100 dark:bg-brand-950 dark:text-brand-300 dark:ring-brand-900"><flux:icon.shield-check class="size-6" /></div>
                <h2 class="mt-4 text-lg font-bold">การตั้งค่าความเป็นส่วนตัว</h2>
                <p class="mt-2 text-sm leading-6 text-slate-500 dark:text-slate-400">คุณออกจากอันดับได้ทุกเมื่อ โดยคะแนนและข้อมูลสุขภาพยังคงเป็นส่วนตัว</p>

                <form wire:submit="savePrivacy" class="mt-5 space-y-4">
                    <flux:checkbox wire:model.live="optIn" label="เข้าร่วม Leaderboard" />
                    <flux:checkbox wire:model="showRealName" label="แสดงชื่อจริง" :disabled="! $optIn" />
                    <p class="text-xs leading-5 text-slate-500 dark:text-slate-400">หากไม่แสดงชื่อจริง ระบบจะใช้รหัสสมาชิกแบบไม่เปิดเผยตัวตน</p>
                    <flux:button type="submit" variant="primary" class="min-h-11 w-full justify-center rounded-xl shadow-lg shadow-brand-600/15" wire:loading.attr="disabled">
                        <span wire:loading.remove wire:target="savePrivacy">บันทึกการตั้งค่า</span>
                        <span wire:loading wire:target="savePrivacy">กำลังบันทึก...</span>
                    </flux:button>
                </form>
            </aside>
        </div>
</div>
