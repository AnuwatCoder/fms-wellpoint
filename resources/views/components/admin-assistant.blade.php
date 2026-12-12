@props(['kind', 'item' => null])
@use('App\Services\Ai\AdminAssistant')
@php
    $review = $item !== null;
    $enabled = app(AdminAssistant::class)->enabled();
    $description = match ($kind) {
        'steps', 'submission' => 'ส่งเฉพาะประเด็นตรวจสอบด้านบน โดยไม่ส่งรูป ชื่อ ข้อความของสมาชิก หรือยอดก้าว',
        'activities' => 'ส่งเฉพาะหัวข้อ วิธีส่งหลักฐาน และความถี่ที่เลือก',
        'challenges' => 'ส่งเฉพาะขอบเขตและตัวชี้วัดที่เลือก',
    };
@endphp
<details class="min-w-0 rounded-2xl border border-indigo-200 bg-indigo-50/70 text-sm dark:border-indigo-900 dark:bg-indigo-950/40 {{ $review ? '' : 'sm:col-span-2' }}"
    x-data="adminAssistant" data-kind="{{ $kind }}" data-url="{{ route('admin.assistant.'.$kind, $item ? [$item] : []) }}">
    <summary class="flex min-h-11 cursor-pointer list-none items-center gap-2 px-3 py-2 font-semibold text-indigo-800 dark:text-indigo-200">
        <flux:icon.sparkles class="size-4 shrink-0" />
        {{ $review ? 'จุดที่ควรตรวจและร่างหมายเหตุ' : 'ช่วยร่างชื่อและรายละเอียด'.($kind === 'activities' ? 'กิจกรรม' : 'ภารกิจ') }}
        <flux:icon.chevron-down class="ms-auto size-4 shrink-0 in-open:rotate-180" />
    </summary>
    <div class="grid min-w-0 gap-3 px-3 pb-3 leading-6">
        @if ($review)
            <ul class="list-disc space-y-1 ps-5 text-slate-700 dark:text-slate-200">
                @foreach (AdminAssistant::checks($item) as $check)
                    <li>{{ $check }}</li>
                @endforeach
            </ul>
        @elseif ($kind === 'activities')
            <label>หัวข้อกิจกรรม
                <select x-ref="theme">
                    @foreach (AdminAssistant::THEMES as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <p>หากใช้หลักฐานจำนวนก้าว ระบบจะเลือกหัวข้อการเดินให้เสมอ</p>
        @endif
        @if ($enabled)
            <p class="text-xs! leading-5! text-slate-600 dark:text-slate-300">เมื่อกดให้ AI ช่วยร่าง ระบบจะ{{ $description }}</p>
        @else
            <p class="text-xs! text-slate-600 dark:text-slate-300">ขณะนี้ AI ปิดอยู่หรือยังไม่พร้อม ใช้แบบร่างในระบบได้</p>
        @endif
        <div class="flex flex-wrap gap-2">
            @if ($enabled)
                <button type="button" x-on:click="ask(true)" x-bind:disabled="busy" class="project-button bg-indigo-700! text-white! hover:bg-indigo-800!">ให้ AI ช่วยร่าง</button>
            @endif
            <button type="button" x-on:click="ask(false)" x-bind:disabled="busy" class="min-h-11 cursor-pointer rounded-xl border border-indigo-300 bg-white px-3 font-semibold text-indigo-800 disabled:opacity-60 dark:bg-indigo-950 dark:text-indigo-200">ดูแบบร่างในระบบ</button>
        </div>
        <div aria-live="polite" x-cloak x-show="busy || message || draft" class="grid gap-2">
            <p x-show="busy">กำลังเตรียมแบบร่าง…</p>
            <p x-show="message" x-text="message"></p>
            <template x-if="draft">
                <div class="grid gap-2 rounded-xl bg-white p-3 wrap-anywhere dark:bg-slate-900">
                    <span class="text-xs font-semibold text-indigo-700 dark:text-indigo-300" x-text="draft.source === 'ai' ? 'แบบร่างจาก AI' : draft.source === 'cached' ? 'แบบร่างจาก AI ที่บันทึกไว้' : 'แบบร่างในระบบ'"></span>
                    <strong @if ($review) x-show="draft.source !== 'local'" @endif x-text="draft.title"></strong>
                    @if ($review)
                        <span class="text-xs font-medium text-slate-500 dark:text-slate-400">ตัวอย่างหมายเหตุถึงสมาชิก</span>
                    @endif
                    <p x-text="draft.body"></p>
                    <p class="text-xs!">{{ $review ? 'ตรวจหลักฐานจริงก่อนตัดสินใจ ผู้ช่วยไม่ได้อ่านภาพหรือบันทึกผลตรวจ' : 'ตรวจข้อความก่อนบันทึก การใช้แบบร่างจะเปลี่ยนเฉพาะชื่อและรายละเอียด' }}</p>
                    <button type="button" class="project-button" x-bind:disabled="applied" x-on:click="applyDraft()">
                        {{ $review ? 'ใส่ในช่องหมายเหตุ' : 'ใช้ชื่อและรายละเอียดนี้' }}
                    </button>
                </div>
            </template>
        </div>
    </div>
</details>
