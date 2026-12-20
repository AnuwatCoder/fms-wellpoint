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
    public const RANK_LIMIT = 10;

    public string $mode = 'individuals';
    public bool $optIn = false;

    public function mount(): void
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 401);
        $this->optIn = $user->profile()->value('leaderboard_opt_in') ?? false;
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
        $leaderboard->updatePrivacy($user, $this->optIn);
        unset($this->rows);
        Flux::toast(variant: 'success', text: 'บันทึกการตั้งค่าอันดับแล้ว');
    }

    /** @return Collection<int, object> */
    #[Computed]
    public function rows(): Collection
    {
        $leaderboard = app(LeaderboardService::class);

        return $this->mode === 'departments'
            ? $leaderboard->departments(limit: self::RANK_LIMIT)
            : $leaderboard->individuals(limit: self::RANK_LIMIT);
    }
}; ?>

<div class="mx-auto w-full max-w-6xl">
        <header>
            <p class="flex items-center gap-2 text-sm font-semibold text-amber-700 dark:text-amber-300"><flux:icon.trophy class="size-5" />WellPoint</p>
            <h1 class="health-title mt-1">อันดับสุขภาพ</h1>
            <p class="mt-2 text-sm leading-6 text-slate-500 dark:text-slate-400">
                @if ($mode === 'departments')
                    {{ $this::RANK_LIMIT }} หน่วยงานที่มีคะแนนสะสมรวมสูงสุด นับเฉพาะสมาชิกที่เลือกเข้าร่วมในแต่ละหน่วยงาน
                @else
                    {{ $this::RANK_LIMIT }} อันดับแรกตามคะแนนสะสมของสมาชิกที่เลือกเข้าร่วม แสดงเฉพาะนามแฝง
                @endif
            </p>
        </header>

        <div class="mt-5 grid gap-5 lg:grid-cols-[minmax(0,1fr)_20rem]">
            <section class="health-card">
                <div class="health-segments">
                    @foreach (['individuals' => 'รายบุคคล', 'departments' => 'รายหน่วยงาน'] as $key => $label)
                        <button type="button" wire:click="setMode('{{ $key }}')" wire:loading.attr="disabled" aria-pressed="{{ $mode === $key ? 'true' : 'false' }}">{{ $label }}</button>
                    @endforeach
                </div>

                @if ($this->rows->isEmpty())
                    <div class="mt-6 rounded-2xl border border-dashed border-slate-300 px-5 py-12 text-center dark:border-slate-700">
                        <flux:icon.trophy class="mx-auto size-9 text-slate-400" />
                        <p class="mt-3 font-medium">ยังไม่มีข้อมูลอันดับ</p>
                        <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">อันดับจะเริ่มแสดงเมื่อสมาชิกเลือกเข้าร่วมและมี WellPoint</p>
                    </div>
                @else
                    <ol class="mt-4 divide-y divide-slate-100 dark:divide-slate-800">
                        @foreach ($this->rows as $row)
                            <li @class(['flex items-center gap-3 py-3 sm:gap-4', 'text-amber-800 dark:text-amber-300' => $row->rank === 1, 'text-slate-900 dark:text-slate-100' => $row->rank !== 1]) wire:key="rank-{{ $mode }}-{{ $row->rank }}">
                                <div @class(['flex size-10 shrink-0 items-center justify-center rounded-full font-bold tabular-nums', 'bg-amber-400 text-amber-950 shadow-sm shadow-amber-500/25' => $row->rank === 1, 'bg-slate-200/80 text-slate-600 dark:bg-slate-800 dark:text-slate-300' => $row->rank !== 1])>#{{ $row->rank }}</div>
                                <div class="min-w-0 flex-1">
                                    <p class="truncate font-semibold">{{ $mode === 'departments' ? $row->name : $row->display_name }}</p>
                                    @if ($mode === 'departments')
                                        <p class="truncate text-sm text-slate-500 dark:text-slate-400">ผู้เข้าร่วม {{ number_format($row->members) }} คน</p>
                                    @endif
                                </div>
                                <div class="text-right">
                                    <p class="text-lg font-bold tabular-nums text-brand-700 dark:text-brand-300">{{ number_format($row->points) }}</p>
                                    <p class="text-xs text-slate-500">{{ $mode === 'departments' ? 'WellPoint รวม' : 'WellPoint' }}</p>
                                </div>
                            </li>
                        @endforeach
                    </ol>
                @endif
            </section>

            <aside class="health-card h-fit lg:sticky lg:top-24">
                <div class="flex size-12 items-center justify-center rounded-2xl bg-brand-50 text-brand-700 ring-1 ring-brand-100 dark:bg-brand-950 dark:text-brand-300 dark:ring-brand-900"><flux:icon.shield-check class="size-6" /></div>
                <h2 class="mt-4 text-lg font-bold">การตั้งค่าความเป็นส่วนตัว</h2>
                <p class="mt-2 text-sm leading-6 text-slate-500 dark:text-slate-400">เมื่อเข้าร่วม ระบบจะแสดงนามแฝงและคะแนนของคุณ และนำคะแนนไปรวมกับหน่วยงานที่คุณสังกัด คุณออกจากอันดับได้ทุกเมื่อ</p>

                <form wire:submit="savePrivacy" class="mt-5 space-y-4">
                    <flux:checkbox wire:model="optIn" label="เข้าร่วมการจัดอันดับ" />
                    <p class="text-xs leading-5 text-slate-500 dark:text-slate-400">
                        หากยังไม่ได้ตั้งนามแฝง ระบบจะสร้างนามแฝงให้โดยอัตโนมัติ
                        <flux:link :href="route('health-profile.edit')">แก้ไขนามแฝง</flux:link>
                    </p>
                    <flux:button type="submit" variant="primary" class="min-h-11 w-full justify-center rounded-xl shadow-lg shadow-brand-600/15" wire:loading.attr="disabled">
                        <span wire:loading.remove wire:target="savePrivacy">บันทึกการตั้งค่า</span>
                        <span wire:loading wire:target="savePrivacy">กำลังบันทึก...</span>
                    </flux:button>
                </form>
            </aside>
        </div>
</div>
