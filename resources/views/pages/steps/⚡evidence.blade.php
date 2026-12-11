<?php

use App\Actions\Steps\SubmitStepEvidence;
use App\Models\StepEvidence;
use App\Models\User;
use Carbon\CarbonImmutable;
use Flux\Flux;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

new #[Title('ส่งหลักฐานจำนวนก้าว')] class extends Component {
    use WithFileUploads, WithPagination;

    public $photo;
    public string $provider = 'apple_health';
    public string $evidenceDate = '';
    public $confirmedSteps = null;
    public $ocrSteps = null;
    public ?string $ocrDate = null;
    public $ocrConfidence = null;
    public ?string $ocrText = null;

    public function mount(): void
    {
        Gate::authorize('create', StepEvidence::class);
        $this->evidenceDate = CarbonImmutable::now((string) config('wellpoint.display_timezone'))->toDateString();
    }

    /** @return array<string, list<mixed>> */
    protected function rules(): array
    {
        return [
            'photo' => [
                'required',
                'file',
                'image',
                'mimes:jpg,jpeg,png,webp',
                'mimetypes:image/jpeg,image/png,image/webp',
                'extensions:jpg,jpeg,png,webp',
                'max:'.config('wellpoint.evidence.max_size_kilobytes'),
                'dimensions:min_width=320,min_height=320,max_width=5000,max_height=5000',
            ],
            'provider' => ['required', 'string', Rule::in(array_keys(config('wellpoint.evidence.providers')))],
            'evidenceDate' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.CarbonImmutable::now((string) config('wellpoint.display_timezone'))->toDateString()],
            'confirmedSteps' => ['required', 'integer', 'min:0', 'max:'.config('wellpoint.evidence.max_steps')],
            'ocrSteps' => ['nullable', 'integer', 'min:0', 'max:'.config('wellpoint.evidence.max_steps')],
            'ocrDate' => ['nullable', 'date_format:Y-m-d'],
            'ocrConfidence' => ['nullable', 'numeric', 'between:0,1'],
            'ocrText' => ['nullable', 'string', 'max:10000'],
        ];
    }

    /** @return array<string, string> */
    protected function validationAttributes(): array
    {
        return [
            'photo' => 'รูปหลักฐาน',
            'provider' => 'แอปหรืออุปกรณ์',
            'evidenceDate' => 'วันที่กิจกรรม',
            'confirmedSteps' => 'จำนวนก้าวที่ยืนยัน',
        ];
    }

    public function submit(SubmitStepEvidence $submitStepEvidence): void
    {
        Gate::authorize('create', StepEvidence::class);
        $validated = $this->validate();
        $user = Auth::user();
        abort_unless($user instanceof User, 401);

        $submitStepEvidence->handle($user, $this->photo, [
            'provider' => $validated['provider'],
            'evidence_date' => $validated['evidenceDate'],
            'confirmed_steps' => (int) $validated['confirmedSteps'],
            'ocr_steps' => isset($validated['ocrSteps']) ? (int) $validated['ocrSteps'] : null,
            'ocr_date' => $validated['ocrDate'] ?? null,
            'ocr_confidence' => isset($validated['ocrConfidence']) ? (float) $validated['ocrConfidence'] : null,
            'ocr_text' => $validated['ocrText'] ?? null,
        ]);

        $this->reset(['photo', 'confirmedSteps', 'ocrSteps', 'ocrDate', 'ocrConfidence', 'ocrText']);
        $this->evidenceDate = CarbonImmutable::now((string) config('wellpoint.display_timezone'))->toDateString();
        $this->resetPage();
        $this->dispatch('evidence-saved');
        Flux::toast(variant: 'success', text: 'ส่งหลักฐานแล้ว ระบบจะคำนวณคะแนนหลังตรวจสอบ');
    }

    /** @return LengthAwarePaginator<int, StepEvidence> */
    #[Computed]
    public function evidences(): LengthAwarePaginator
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 401);

        return StepEvidence::query()
            ->whereBelongsTo($user)
            ->latest('created_at')
            ->paginate(8);
    }
}; ?>

<div class="mx-auto w-full max-w-6xl pb-28 lg:pb-4">
        <header class="mb-5 px-1 sm:mb-7 sm:px-0">
            <div class="flex items-center gap-2 text-xs font-semibold uppercase tracking-[0.15em] text-brand-700 dark:text-brand-300">
                <span class="size-2 rounded-full bg-brand-500"></span>
                STEP EVIDENCE
            </div>
            <h1 class="mt-2 text-2xl font-bold tracking-tight text-slate-950 sm:text-3xl dark:text-white">ส่งหลักฐานจำนวนก้าว</h1>
            <p class="mt-2 max-w-2xl text-sm leading-6 text-slate-500 dark:text-slate-400">ครอปภาพและอ่านข้อความบนอุปกรณ์ของคุณ จากนั้นตรวจสอบตัวเลขก่อนส่ง ไฟล์ต้นฉบับจะเก็บในพื้นที่ส่วนตัว</p>

            <ol class="mt-5 grid grid-cols-3 gap-2" aria-label="ขั้นตอนการส่งหลักฐาน">
                <li class="rounded-2xl bg-brand-600 px-3 py-2.5 text-white shadow-sm shadow-brand-600/20">
                    <span class="block text-[0.65rem] font-bold text-brand-100">01</span>
                    <span class="mt-0.5 block truncate text-xs font-semibold sm:text-sm">เลือกรูป</span>
                </li>
                <li class="rounded-2xl bg-white px-3 py-2.5 text-slate-700 ring-1 ring-slate-200 dark:bg-slate-900 dark:text-slate-200 dark:ring-slate-800">
                    <span class="block text-[0.65rem] font-bold text-amber-600 dark:text-amber-400">02</span>
                    <span class="mt-0.5 block truncate text-xs font-semibold sm:text-sm">ตรวจข้อมูล</span>
                </li>
                <li class="rounded-2xl bg-white px-3 py-2.5 text-slate-700 ring-1 ring-slate-200 dark:bg-slate-900 dark:text-slate-200 dark:ring-slate-800">
                    <span class="block text-[0.65rem] font-bold text-slate-400">03</span>
                    <span class="mt-0.5 block truncate text-xs font-semibold sm:text-sm">รออนุมัติ</span>
                </li>
            </ol>
        </header>

        <div class="grid gap-6 xl:grid-cols-[1.15fr_0.85fr]">
            <section
                wire:ignore
                x-data="evidenceCapture($wire)"
                x-on:evidence-saved.window="resetCapture(); $refs.file.value = ''"
                class="rounded-[2rem] bg-white p-4 shadow-sm ring-1 ring-slate-200 sm:p-6 dark:bg-slate-900 dark:ring-slate-800"
            >
                <div class="flex items-start gap-3">
                    <div class="flex size-11 shrink-0 items-center justify-center rounded-2xl bg-brand-50 text-brand-700 dark:bg-brand-950 dark:text-brand-300"><flux:icon.smartphone class="size-6" /></div>
                    <div>
                        <h2 class="font-bold">1. เลือกและจัดกรอบภาพ</h2>
                        <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">JPG, PNG หรือ WebP ไม่เกิน 5 MB</p>
                    </div>
                </div>

                <label class="group mt-5 flex min-h-40 cursor-pointer flex-col items-center justify-center rounded-[1.65rem] border-2 border-dashed border-brand-200 bg-linear-to-br from-brand-50 to-emerald-50/30 px-5 py-7 text-center transition hover:-translate-y-0.5 hover:border-brand-400 hover:shadow-lg hover:shadow-brand-900/5 dark:border-brand-800 dark:from-brand-950/50 dark:to-slate-900">
                    <span class="flex size-14 items-center justify-center rounded-2xl bg-white text-brand-600 shadow-sm ring-1 ring-brand-100 transition group-hover:scale-105 dark:bg-slate-900 dark:text-brand-300 dark:ring-brand-900"><flux:icon.footprints class="size-7" /></span>
                    <span class="mt-2 font-semibold">แตะเพื่อเลือกรูปหรือถ่ายภาพ</span>
                    <span class="mt-1 text-xs text-slate-500 dark:text-slate-400">ควรเห็นวันที่และจำนวนก้าวชัดเจน</span>
                    <input x-ref="file" x-on:change="select" type="file" accept="image/jpeg,image/png,image/webp" capture="environment" class="sr-only">
                </label>

                <div x-show="previewUrl" x-cloak class="mt-5">
                    <div x-ref="cropArea" class="overflow-hidden rounded-[1.65rem] bg-slate-950 shadow-inner">
                        <img x-ref="sourceImage" x-bind:src="previewUrl" alt="ภาพหลักฐานที่เลือก" class="max-h-[28rem] w-full object-contain">
                    </div>
                    <div class="mt-4 flex flex-col gap-2 sm:flex-row">
                        <flux:button x-on:click="useCrop" x-bind:disabled="busy" variant="primary" class="justify-center">ใช้ภาพที่ครอปและอ่าน OCR</flux:button>
                        <flux:button x-on:click="useOriginal" x-bind:disabled="busy" variant="outline" class="justify-center">ใช้ภาพเต็ม</flux:button>
                    </div>
                </div>

                <div x-show="busy || ready" x-cloak class="mt-5 rounded-2xl bg-slate-50 p-4 ring-1 ring-inset ring-slate-200 dark:bg-slate-950/50 dark:ring-slate-800">
                    <div class="flex items-center justify-between gap-4 text-sm">
                        <span x-text="status"></span>
                        <span class="font-semibold tabular-nums" x-text="ready ? 'พร้อม' : `${Math.max(uploadProgress, ocrProgress)}%`"></span>
                    </div>
                    <div class="mt-3 h-2 overflow-hidden rounded-full bg-slate-100 dark:bg-slate-800">
                        <div class="h-full rounded-full bg-brand-500 transition-all" x-bind:style="`width: ${ready ? 100 : Math.max(uploadProgress, ocrProgress)}%`"></div>
                    </div>
                    <p class="mt-3 text-xs text-slate-500 dark:text-slate-400">OCR ทำงานภายในเบราว์เซอร์ ข้อความจะถูกส่งพร้อมแบบฟอร์มเมื่อคุณกดยืนยันเท่านั้น</p>
                </div>

                <p x-show="error" x-text="error" x-cloak role="alert" class="mt-4 rounded-xl bg-red-50 px-4 py-3 text-sm text-red-700 dark:bg-red-950/40 dark:text-red-300"></p>
            </section>

            <form wire:submit="submit" class="h-fit rounded-[2rem] bg-white p-5 shadow-sm ring-1 ring-slate-200 sm:p-6 xl:sticky xl:top-24 dark:bg-slate-900 dark:ring-slate-800">
                <div class="flex items-start gap-3">
                    <div class="flex size-11 shrink-0 items-center justify-center rounded-2xl bg-amber-50 text-amber-700 dark:bg-amber-950 dark:text-amber-300"><flux:icon.shield-check class="size-6" /></div>
                    <div>
                        <h2 class="font-bold">2. ตรวจสอบและยืนยัน</h2>
                        <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">แก้ไขข้อมูลที่ OCR อ่านไม่ถูกต้องได้</p>
                    </div>
                </div>

                <div class="mt-6 space-y-5">
                    <flux:select wire:model="provider" label="แอปหรืออุปกรณ์" required>
                        @foreach (config('wellpoint.evidence.providers') as $value => $label)
                            <flux:select.option value="{{ $value }}">{{ $label }}</flux:select.option>
                        @endforeach
                    </flux:select>

                    <flux:input wire:model="evidenceDate" type="date" label="วันที่กิจกรรม" required />
                    <flux:input wire:model="confirmedSteps" type="number" min="0" max="200000" inputmode="numeric" label="จำนวนก้าวที่ยืนยัน" required />

                    @if ($ocrConfidence !== null)
                        <div class="rounded-2xl bg-slate-50 p-4 text-sm dark:bg-slate-800/60">
                            <div class="flex items-center justify-between gap-3">
                                <span class="font-medium">ความมั่นใจของ OCR</span>
                                <span class="font-bold tabular-nums">{{ number_format((float) $ocrConfidence * 100, 0) }}%</span>
                            </div>
                            <p class="mt-2 text-xs text-slate-500 dark:text-slate-400">ข้อมูลนี้ช่วยจัดลำดับการตรวจสอบ ไม่ได้ใช้อนุมัติอัตโนมัติ</p>
                        </div>
                    @endif

                    @error('photo') <p role="alert" class="text-sm text-red-600 dark:text-red-400">{{ $message }}</p> @enderror
                    @error('ocrText') <p role="alert" class="text-sm text-red-600 dark:text-red-400">{{ $message }}</p> @enderror

                    <flux:button type="submit" variant="primary" class="min-h-12 w-full justify-center rounded-xl shadow-lg shadow-brand-600/15" wire:loading.attr="disabled">
                        <span wire:loading.remove wire:target="submit">ยืนยันและส่งตรวจสอบ</span>
                        <span wire:loading wire:target="submit">กำลังบันทึก...</span>
                    </flux:button>
                </div>
            </form>
        </div>

        <section class="mt-6 rounded-[2rem] bg-white p-4 shadow-sm ring-1 ring-slate-200 sm:p-6 dark:bg-slate-900 dark:ring-slate-800">
            <div class="flex items-center justify-between gap-3">
                <div>
                    <p class="text-xs font-semibold uppercase tracking-[0.14em] text-brand-700 dark:text-brand-300">MY ACTIVITY</p>
                    <h2 class="mt-1 text-xl font-bold">ประวัติหลักฐานของฉัน</h2>
                </div>
                <span class="flex size-10 items-center justify-center rounded-2xl bg-brand-50 text-brand-700 dark:bg-brand-950 dark:text-brand-300"><flux:icon.activity class="size-5" /></span>
            </div>
            @if ($this->evidences->isEmpty())
                <p class="mt-5 rounded-2xl border border-dashed border-slate-300 px-5 py-8 text-center text-sm text-slate-500 dark:border-slate-700 dark:text-slate-400">ยังไม่มีรายการที่ส่งเข้าระบบ</p>
            @else
                <div class="mt-5 grid gap-3 md:grid-cols-2">
                    @foreach ($this->evidences as $evidence)
                        <article class="flex items-center gap-3 rounded-2xl bg-slate-50 p-3 ring-1 ring-inset ring-slate-200 transition hover:bg-white hover:shadow-sm dark:bg-slate-950/50 dark:ring-slate-800 dark:hover:bg-slate-950" wire:key="evidence-{{ $evidence->id }}">
                            <a href="{{ route('steps.evidence.file', $evidence) }}" target="_blank" class="flex size-12 shrink-0 items-center justify-center rounded-xl bg-slate-100 text-slate-600 hover:bg-brand-50 hover:text-brand-700 dark:bg-slate-800 dark:text-slate-300"><flux:icon.footprints class="size-5" /></a>
                            <div class="min-w-0 flex-1">
                                <p class="font-semibold">{{ number_format($evidence->confirmed_steps) }} ก้าว</p>
                                <p class="text-sm text-slate-500 dark:text-slate-400">{{ $evidence->evidence_date->translatedFormat('j M Y') }}</p>
                            </div>
                            <flux:badge :color="match ($evidence->status->value) { 'approved' => 'green', 'rejected' => 'red', default => 'amber' }" size="sm">
                                {{ match ($evidence->status->value) { 'approved' => 'อนุมัติ', 'rejected' => 'ไม่อนุมัติ', default => 'รอตรวจ' } }}
                            </flux:badge>
                        </article>
                    @endforeach
                </div>
                <div class="mt-5">{{ $this->evidences->links() }}</div>
            @endif
        </section>
</div>
