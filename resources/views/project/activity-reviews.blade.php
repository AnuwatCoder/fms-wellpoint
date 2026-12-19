@use('App\Services\ActivityService')
<div x-data="{ preview: null }" class="grid min-w-0 gap-4 px-4 pb-5 sm:px-6 xl:grid-cols-2">
    @foreach ($items as $row)
        @php($submitted = $row->submitted_at->setTimezone($zone))
        <article class="project-card border border-slate-200 p-4! shadow-none! dark:border-slate-700">
            <div class="flex items-start justify-between gap-3">
                <div>
                    <h2>{{ $row->activity->name }}</h2>
                    <p>{{ $row->user->name }} · {{ $submitted->format('d/m/Y H:i') }}</p>
                </div>
                <flux:badge color="teal" class="shrink-0">{{ number_format($row->submission_data['points']) }} คะแนน</flux:badge>
            </div>
            <div class="flex flex-wrap items-center justify-between gap-2 text-sm">
                <span>
                    {{ ActivityService::MODES[$row->submission_data['mode']] }}
                    @isset ($row->submission_data['steps'])
                        · {{ number_format($row->submission_data['steps']) }} ก้าว
                    @endisset
                </span>
                @if ($row->evidence_path)
                    <flux:modal.trigger name="evidence-preview">
                        <button type="button" aria-haspopup="dialog" class="project-link"
                            data-url="{{ URL::temporarySignedRoute('activities.file', now()->addMinutes(10), ['submission' => $row->id]) }}"
                            data-member="{{ $row->user->name }}" data-date="{{ $submitted->format('d/m/Y') }}"
                            x-on:click="preview = $el.dataset">
                            <flux:icon.photo class="size-5" /> เปิดดูภาพหลักฐาน
                        </button>
                    </flux:modal.trigger>
                @endif
            </div>
            @if ($row->risk_level === 'high')
                <p class="rounded-xl bg-rose-50 p-3 font-semibold text-rose-700! dark:bg-rose-950 dark:text-rose-200!">พบภาพซ้ำ กรุณาตรวจสอบก่อนอนุมัติ</p>
            @endif
            @if ($row->user_id === auth()->id())
                <p>รอผู้ดูแลคนอื่นตรวจสอบ</p>
            @else
                <form data-assistant-form class="grid min-w-0 gap-3" method="post" action="{{ route('project.review', $row) }}">
                    @csrf
                    <x-admin-assistant kind="submission" :item="$row" />
                    <label>หมายเหตุ
                        <input name="note" maxlength="500" placeholder="ระบุเหตุผลเมื่อไม่อนุมัติ">
                    </label>
                    <div class="grid grid-cols-2 gap-2">
                        <flux:button type="submit" name="decision" value="approved" variant="primary" class="min-h-11">อนุมัติ</flux:button>
                        <flux:button type="submit" name="decision" value="rejected" class="min-h-11 text-rose-700! dark:text-rose-300!">ไม่อนุมัติ</flux:button>
                    </div>
                </form>
            @endif
        </article>
    @endforeach
    <x-evidence-preview />
</div>
