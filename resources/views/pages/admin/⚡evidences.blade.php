<?php

use App\Actions\Steps\ReviewStepEvidence;
use App\Enums\RiskLevel;
use App\Enums\StepEvidenceStatus;
use App\Models\StepEvidence;
use App\Services\AdminMetrics;
use Flux\Flux;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('ตรวจสอบหลักฐาน')] class extends Component {
    use WithPagination;

    public string $status = 'pending';
    public string $risk = '';
    public string $search = '';
    /** @var array<int, int|string|null> */
    public array $approvedSteps = [];
    /** @var array<int, string> */
    public array $reviewNotes = [];

    public function mount(): void
    {
        $risk = request()->query('risk');
        $this->risk = is_string($risk) && RiskLevel::tryFrom($risk) ? $risk : '';
        $this->search = is_string(request()->query('search')) ? request()->string('search')->substr(0, 255)->toString() : '';
    }

    public function rendering(): void
    {
        if ($this->evidences->currentPage() > $this->evidences->lastPage()) {
            $this->setPage($this->evidences->lastPage());
            unset($this->evidences);
        }

        foreach ($this->evidences as $evidence) {
            if ($evidence->status === StepEvidenceStatus::Pending && $evidence->user_id !== auth()->id()
                && ! array_key_exists($evidence->id, $this->approvedSteps)) {
                $this->approvedSteps[$evidence->id] = $evidence->confirmed_steps;
            }
        }
    }

    public function updatedStatus(): void
    {
        $this->resetPage();
    }

    public function updatedRisk(): void
    {
        $this->resetPage();
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function approve(int $evidenceId, ReviewStepEvidence $review): void
    {
        $evidence = StepEvidence::query()->findOrFail($evidenceId);
        Gate::authorize('review', $evidence);
        $reviewer = Auth::user();
        abort_unless($reviewer instanceof \App\Models\User, 401);
        $field = "approvedSteps.{$evidenceId}";
        $validated = $this->validate([
            $field => ['required', 'integer', 'between:0,'.config('wellpoint.evidence.max_steps')],
            "reviewNotes.{$evidenceId}" => ['nullable', 'string', 'max:1000'],
        ], [
            "{$field}.required" => 'กรุณากรอกจำนวนก้าวที่อนุมัติ',
            "{$field}.integer" => 'จำนวนก้าวต้องเป็นจำนวนเต็ม',
            "{$field}.between" => 'จำนวนก้าวต้องอยู่ระหว่าง :min ถึง :max ก้าว',
        ], ["reviewNotes.{$evidenceId}" => 'หมายเหตุ']);
        $note = $this->reviewNotes[$evidenceId] ?? null;

        $review->approve($reviewer, $evidence, filled($note) ? $note : null, (int) $validated['approvedSteps'][$evidenceId]);
        unset($this->approvedSteps[$evidenceId], $this->reviewNotes[$evidenceId]);
        unset($this->evidences, $this->metrics);
        Flux::toast(variant: 'success', text: 'อนุมัติหลักฐานและคำนวณ WellPoint แล้ว');
    }

    public function reject(int $evidenceId, ReviewStepEvidence $review): void
    {
        $this->validate([
            "reviewNotes.{$evidenceId}" => ['required', 'string', 'min:3', 'max:1000'],
        ], [], ["reviewNotes.{$evidenceId}" => 'เหตุผล']);
        $evidence = StepEvidence::query()->findOrFail($evidenceId);
        Gate::authorize('review', $evidence);
        $reviewer = Auth::user();
        abort_unless($reviewer instanceof \App\Models\User, 401);

        $review->reject($reviewer, $evidence, $this->reviewNotes[$evidenceId]);
        unset($this->approvedSteps[$evidenceId], $this->reviewNotes[$evidenceId]);
        unset($this->evidences, $this->metrics);
        Flux::toast(variant: 'success', text: 'บันทึกผลไม่อนุมัติแล้ว');
    }

    /** @return array<string, int> */
    #[Computed]
    public function metrics(): array
    {
        return app(AdminMetrics::class)->summary();
    }

    /** @return LengthAwarePaginator<int, StepEvidence> */
    #[Computed]
    public function evidences(): LengthAwarePaginator
    {
        return StepEvidence::query()
            ->with(['user:id,name,email,employee_no,department_id', 'user.department:id,name'])
            ->when($this->status !== '', fn ($query) => $query->where('status', $this->status))
            ->when($this->risk !== '', fn ($query) => $query->where('risk_level', $this->risk))
            ->when(filled($this->search), function ($query): void {
                $query->whereHas('user', function ($userQuery): void {
                    $userQuery->where('name', 'like', '%'.$this->search.'%')
                        ->orWhere('email', 'like', '%'.$this->search.'%')
                        ->orWhere('employee_no', 'like', '%'.$this->search.'%');
                });
            })
            ->orderByRaw("CASE risk_level WHEN 'high' THEN 1 WHEN 'medium' THEN 2 ELSE 3 END")
            ->oldest('created_at')
            ->oldest('id')
            ->paginate();
    }
}; ?>

<div class="mx-auto w-full max-w-6xl">
        <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
            <div>
                <p class="text-sm font-semibold text-indigo-700 dark:text-indigo-300">ผู้ดูแลระบบ</p>
                <h1 class="health-title mt-1">ศูนย์ตรวจสอบหลักฐาน</h1>
                <p class="mt-2 text-sm text-slate-500 dark:text-slate-400">เรียงหลักฐานความเสี่ยงสูงก่อน ระบบบันทึกประวัติการตรวจทุกครั้ง</p>
            </div>
            @can('reports.export')
                <flux:button :href="route('admin.evidences.export', array_filter(['status' => $status, 'risk' => $risk]))" icon="arrow-down-tray" variant="outline">ส่งออก CSV</flux:button>
            @endcan
        </div>

        <section aria-label="สรุปการตรวจสอบ" class="mt-6 grid grid-cols-2 gap-3 lg:grid-cols-5">
            @foreach ([
                ['label' => 'รอตรวจสอบ', 'value' => $this->metrics['pending'], 'color' => 'text-amber-600'],
                ['label' => 'ความเสี่ยงสูง', 'value' => $this->metrics['highRisk'], 'color' => 'text-red-600'],
                ['label' => 'อนุมัติวันนี้', 'value' => $this->metrics['approvedToday'], 'color' => 'text-emerald-600'],
                ['label' => 'สมาชิกมีข้อมูลวันนี้', 'value' => $this->metrics['activeMembers'], 'color' => 'text-sky-600'],
                ['label' => 'WellPoint วันนี้', 'value' => $this->metrics['pointsToday'], 'color' => 'text-brand-600'],
            ] as $metric)
                <article class="health-card p-4! last:col-span-2 lg:last:col-span-1">
                    <p class="text-xs text-slate-500 dark:text-slate-400">{{ $metric['label'] }}</p>
                    <p class="mt-2 text-2xl font-bold tabular-nums {{ $metric['color'] }}">{{ number_format($metric['value']) }}</p>
                </article>
            @endforeach
        </section>

        <section class="health-card mt-5" x-data="{ preview: null }">
            <div class="grid gap-3 md:grid-cols-3">
                <flux:input wire:model.live.debounce.350ms="search" type="search" label="ค้นหาสมาชิก" placeholder="ชื่อ อีเมล หรือรหัสบุคลากร" />
                <flux:select wire:model.live="status" label="สถานะ">
                    <flux:select.option value="">ทั้งหมด</flux:select.option>
                    <flux:select.option value="pending">รอตรวจสอบ</flux:select.option>
                    <flux:select.option value="approved">อนุมัติแล้ว</flux:select.option>
                    <flux:select.option value="rejected">ไม่อนุมัติ</flux:select.option>
                </flux:select>
                <flux:select wire:model.live="risk" label="ความเสี่ยง">
                    <flux:select.option value="">ทุกระดับ</flux:select.option>
                    <flux:select.option value="high">สูง</flux:select.option>
                    <flux:select.option value="medium">กลาง</flux:select.option>
                    <flux:select.option value="low">ต่ำ</flux:select.option>
                </flux:select>
            </div>

            @error('review') <p role="alert" class="mt-3 text-sm text-red-600 dark:text-red-400">{{ $message }}</p> @enderror

            @if ($this->evidences->isEmpty())
                <div class="mt-6 rounded-2xl border border-dashed border-slate-300 px-5 py-12 text-center dark:border-slate-700">
                    <flux:icon.shield-check class="mx-auto size-9 text-slate-400" />
                    <p class="mt-3 font-medium">ไม่พบหลักฐานตามตัวกรอง</p>
                </div>
            @else
                <div class="mt-6 grid grid-cols-1 gap-4 xl:grid-cols-2">
                    @foreach ($this->evidences as $evidence)
                        <article class="overflow-hidden rounded-2xl border border-slate-200 dark:border-slate-800" wire:key="review-{{ $evidence->id }}">
                            <div class="grid grid-cols-1 sm:grid-cols-[minmax(9rem,34%)_minmax(0,1fr)]">
                                @if ($evidence->file_path)
                                    @php($imageUrl = URL::temporarySignedRoute('steps.evidence.file', now()->addMinutes(10), ['evidence' => $evidence->id]))
                                    <flux:modal.trigger name="evidence-preview">
                                        <button
                                            type="button"
                                            aria-haspopup="dialog"
                                            data-url="{{ $imageUrl }}"
                                            data-member="{{ $evidence->user->name }}"
                                            data-date="{{ $evidence->evidence_date->format('d/m/Y') }}"
                                            x-on:click="preview = $el.dataset"
                                            class="relative min-h-44 cursor-zoom-in overflow-hidden bg-slate-100 dark:bg-slate-950"
                                        >
                                            <img src="{{ $imageUrl }}" alt="หลักฐานของ {{ $evidence->user->name }}" class="absolute inset-0 size-full object-contain pb-9" loading="lazy">
                                            <span class="absolute bottom-2 left-2 rounded-lg bg-black/70 px-2 py-1 text-xs text-white">เปิดภาพเต็ม</span>
                                        </button>
                                    </flux:modal.trigger>
                                @else
                                    <span class="p-2 text-xs text-slate-500">ลบภาพแล้ว</span>
                                @endif
                                <div class="min-w-0 p-4">
                                    <div class="flex items-start justify-between gap-3">
                                        <div class="min-w-0">
                                            <h2 class="truncate font-bold">{{ $evidence->user->name }}</h2>
                                            <p class="truncate text-xs text-slate-500 dark:text-slate-400">{{ $evidence->user->employee_no ?: $evidence->user->email }} · {{ $evidence->user->department?->name ?: 'ไม่ระบุหน่วยงาน' }}</p>
                                        </div>
                                        <flux:badge :color="match ($evidence->risk_level) { RiskLevel::High => 'red', RiskLevel::Medium => 'amber', default => 'green' }" size="sm">
                                            เสี่ยง{{ match ($evidence->risk_level) { RiskLevel::High => 'สูง', RiskLevel::Medium => 'กลาง', default => 'ต่ำ' } }}
                                        </flux:badge>
                                    </div>

                                    <dl class="mt-4 grid grid-cols-2 gap-3 text-sm">
                                        <div><dt class="text-xs text-slate-500">{{ $evidence->status === StepEvidenceStatus::Approved ? 'อนุมัติแล้ว' : 'สมาชิกยืนยัน' }}</dt><dd class="mt-1 font-bold tabular-nums">{{ number_format($evidence->confirmed_steps) }} ก้าว</dd></div>
                                        <div><dt class="text-xs text-slate-500">OCR</dt><dd class="mt-1 font-semibold tabular-nums">{{ $evidence->ocr_steps === null ? '—' : number_format($evidence->ocr_steps).' ก้าว' }}</dd></div>
                                        <div><dt class="text-xs text-slate-500">วันที่</dt><dd class="mt-1">{{ $evidence->evidence_date->format('d/m/Y') }}</dd></div>
                                        <div><dt class="text-xs text-slate-500">วันที่จาก OCR</dt><dd class="mt-1">{{ $evidence->ocr_date?->format('d/m/Y') ?? '—' }}</dd></div>
                                        <div><dt class="text-xs text-slate-500">Risk score</dt><dd class="mt-1 tabular-nums">{{ number_format((float) $evidence->risk_score, 0) }}/100</dd></div>
                                    </dl>
                                </div>
                            </div>

                            @if ($evidence->status === StepEvidenceStatus::Pending && $evidence->user_id === auth()->id())
                                <p class="p-4 text-sm">รอผู้ดูแลคนอื่นตรวจสอบ</p>
                            @elseif ($evidence->status === StepEvidenceStatus::Pending)
                                <div data-assistant-form class="border-t border-slate-200 p-4 dark:border-slate-800">
                                    <x-admin-assistant kind="steps" :item="$evidence" />
                                    <div class="mt-3">
                                        <flux:input wire:model="approvedSteps.{{ $evidence->id }}" type="number" min="0" :max="config('wellpoint.evidence.max_steps')" step="1" inputmode="numeric" label="จำนวนก้าวที่อนุมัติ" description="แก้ให้ตรงกับภาพก่อนกดอนุมัติ ระบบจะใช้ยอดนี้คำนวณคะแนน" required />
                                    </div>
                                    <div data-review-note class="mt-3">
                                        <flux:textarea wire:model="reviewNotes.{{ $evidence->id }}" label="หมายเหตุ/เหตุผล" rows="2" placeholder="จำเป็นเมื่อไม่อนุมัติ" />
                                    </div>
                                    <div class="mt-3 grid grid-cols-2 gap-2">
                                        <flux:button wire:click="approve({{ $evidence->id }})" wire:confirm="ยืนยันอนุมัติและคำนวณคะแนนตามจำนวนก้าวที่กรอก?" variant="primary" class="justify-center">อนุมัติ</flux:button>
                                        <flux:button wire:click="reject({{ $evidence->id }})" wire:confirm="ยืนยันไม่อนุมัติหลักฐานนี้?" variant="danger" class="justify-center">ไม่อนุมัติ</flux:button>
                                    </div>
                                    @error("reviewNotes.{$evidence->id}") <p class="mt-2 text-sm text-red-600 dark:text-red-400">{{ $message }}</p> @enderror
                                </div>
                            @else
                                <div class="border-t border-slate-200 px-4 py-3 text-sm dark:border-slate-800">
                                    <flux:badge :color="$evidence->status === StepEvidenceStatus::Approved ? 'green' : 'red'">
                                        {{ $evidence->status === StepEvidenceStatus::Approved ? 'อนุมัติแล้ว' : 'ไม่อนุมัติ' }}
                                    </flux:badge>
                                </div>
                            @endif
                        </article>
                    @endforeach
                </div>
            @endif
            @if ($this->evidences->hasPages())
                <div class="mt-6">{{ $this->evidences->links() }}</div>
            @endif

            <x-evidence-preview />
        </section>
</div>
