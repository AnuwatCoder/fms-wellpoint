@use('App\Services\ActivityService')
@use('App\Services\ChallengeService')
@php
    $zone = config('wellpoint.display_timezone');
    $back = route('project.admin', [$section, ...$filters]);
    $hasDates = in_array($section, ['activities', 'challenges'], true);
    $badgeMetrics = [...ChallengeService::METRICS, 'completed_challenges' => 'ภารกิจที่สำเร็จ'];
    $mode = old('evidence_type', $item->evidence_type ?? 'photo');
    $frequency = old('frequency', $item->frequency ?? 'once');
    $period = $rulesLocked ? $item->period_type : old('period_type', $item->period_type ?? 'daily');
@endphp

<x-project-page :title="($item->exists ? 'แก้ไข' : 'เพิ่ม').$label" admin>
    <x-slot:actions>
        <a class="project-link" href="{{ $back }}"><flux:icon.arrow-left class="size-4" /> กลับไปยังรายการ</a>
    </x-slot:actions>

    @if ($section === 'activities' && $categories->isEmpty())
        <section class="project-card justify-items-center py-10 text-center">
            <flux:icon.tag class="size-9 text-brand-600" />
            <h2>เพิ่มหมวดหมู่ก่อนสร้างกิจกรรม</h2>
            <p>ทุกกิจกรรมต้องอยู่ในหมวดหมู่เพื่อให้สมาชิกค้นหาได้</p>
            <a href="{{ route('project.admin', ['categories', 'create' => 1]) }}" class="project-button">เพิ่มหมวดหมู่</a>
        </section>
    @else
        <form id="editor" data-assistant-form method="post" action="{{ route('project.save', [$section, $item->getKey(), ...$filters]) }}"
            class="grid min-w-0 items-start gap-5 lg:grid-cols-[1.1fr_1fr]"
            x-data="{
                mode: @js($mode), frequency: @js($frequency), period: @js($period),
                get manual() { return ['photo', 'admin_confirmation'].includes(this.mode) || this.frequency === 'unlimited' }
            }">
            @csrf
            <section class="project-card gap-4">
                <h2 class="flex items-center gap-2"><flux:icon.document-text class="size-5 text-brand-600 dark:text-brand-300" /> ข้อมูล{{ $label }}</h2>
                <label>ชื่อ{{ $label }}
                    <input name="name" required maxlength="120" value="{{ old('name', $item->name) }}">
                </label>
                <label>รายละเอียด (ถ้ามี)
                    <textarea name="description" maxlength="1000" rows="3">{{ old('description', $item->description) }}</textarea>
                </label>
                @if ($section === 'activities')
                    <x-project-select name="activity_category_id" label="หมวดหมู่"
                        :options="$categories->mapWithKeys(fn ($group) => [$group->id => $group->name.($group->is_active ? '' : ' (ปิดใช้งาน)')])"
                        :value="$item->activity_category_id ?? $filters['category'] ?? null" />
                @endif
                @if ($hasDates)
                    <x-project-select name="status" label="สถานะ" :options="$statuses" :value="$item->status ?? 'draft'" />
                    <div class="grid min-w-0 sm:grid-cols-2">
                        <x-admin-assistant :kind="$section" />
                    </div>
                @endif
            </section>

            <div class="grid min-w-0 gap-5">
                @if ($section === 'activities')
                    <section class="project-card gap-4">
                        <h2 class="flex items-center gap-2"><flux:icon.clipboard-document-list class="size-5 text-brand-600 dark:text-brand-300" /> การเข้าร่วมและคะแนน</h2>
                        <div class="grid gap-4 sm:grid-cols-2">
                            <x-project-select label="หลักฐาน" name="evidence_type" :options="ActivityService::MODES" :value="$item->evidence_type" x-model="mode" />
                            <x-project-select label="ความถี่" name="frequency" :options="ActivityService::FREQUENCIES" :value="$item->frequency" x-model="frequency" />
                        </div>
                        <label x-cloak x-show="mode === 'step_count'">จำนวนก้าวขั้นต่ำ
                            <input type="number" inputmode="numeric" name="minimum_steps" min="1" max="200000"
                                x-bind:required="mode === 'step_count'" x-bind:disabled="mode !== 'step_count'"
                                value="{{ old('minimum_steps', $item->configuration['minimum_steps'] ?? null) }}">
                        </label>
                        <div x-show="!manual" x-cloak>
                            <x-project-select label="การตรวจสอบ" name="approval_mode" :options="ActivityService::APPROVALS" :value="$item->approval_mode" x-bind:disabled="manual" />
                        </div>
                        <div x-show="manual" class="flex items-start gap-2 rounded-xl bg-brand-50 p-3 dark:bg-brand-950">
                            <input type="hidden" name="approval_mode" value="manual" x-bind:disabled="!manual">
                            <flux:icon.shield-check class="size-5 shrink-0 text-brand-700 dark:text-brand-300" />
                            <p>ผู้ดูแลต้องตรวจทุกครั้งเมื่อใช้รูปภาพ การยืนยันโดยผู้ดูแล หรือการเข้าร่วมไม่จำกัดครั้ง</p>
                        </div>
                        <div class="grid gap-4 sm:grid-cols-2">
                            <label>คะแนนต่อครั้ง
                                <input type="number" name="points" min="0" max="1000000" required value="{{ old('points', $item->points ?? 0) }}">
                            </label>
                            <label>คะแนนรวมสูงสุดต่อคน
                                <input type="number" name="maximum_points" min="1" max="10000000" placeholder="ไม่จำกัด" value="{{ old('maximum_points', $item->maximum_points) }}">
                            </label>
                        </div>
                    </section>
                @elseif ($section === 'challenges')
                    @if ($rulesLocked)
                        <p class="flex items-start gap-2 rounded-xl bg-amber-50 p-4 text-sm text-amber-900 dark:bg-amber-950 dark:text-amber-200">
                            <flux:icon.information-circle class="size-5 shrink-0" />
                            มีผู้เข้าร่วมแล้ว แก้ไขได้เฉพาะชื่อ รายละเอียด และสถานะ
                        </p>
                    @endif
                    <fieldset @disabled($rulesLocked) class="project-card gap-4">
                        <h2 class="flex items-center gap-2"><flux:icon.flag class="size-5 text-brand-600 dark:text-brand-300" /> กติกาภารกิจ</h2>
                        <x-project-select label="ขอบเขต" name="scope_type" :options="ChallengeService::SCOPES" :value="$item->scope_type" :locked="$rulesLocked" />
                        <x-project-select label="ตัวชี้วัด" name="metric" :options="ChallengeService::METRICS" :value="$item->metric" :locked="$rulesLocked" />
                        <div class="grid gap-4 sm:grid-cols-2">
                            <label>เป้าหมาย
                                <input name="target_value" type="number" min="1" max="1000000000" required value="{{ $rulesLocked ? $item->target_value : old('target_value', $item->target_value) }}">
                            </label>
                            <label>คะแนนโบนัสต่อคน
                                <input name="bonus_points" type="number" min="0" max="1000000" required value="{{ $rulesLocked ? $item->bonus_points : old('bonus_points', $item->bonus_points ?? 0) }}">
                            </label>
                        </div>
                    </fieldset>
                @endif

                @if ($hasDates)
                    <fieldset @disabled($rulesLocked) class="project-card gap-4">
                        <h2 class="flex items-center gap-2"><flux:icon.calendar-days class="size-5 text-brand-600 dark:text-brand-300" /> ระยะเวลา (เวลาไทย)</h2>
                        @if ($section === 'challenges')
                            <x-project-select label="ระยะเวลานับจากวันเริ่ม" name="period_type" x-model="period" :locked="$rulesLocked"
                                :options="['daily' => '1 วัน', 'weekly' => '7 วัน', 'monthly' => '1 เดือน', 'custom' => 'กำหนดวันสิ้นสุดเอง']" :value="$period" />
                        @else
                            <p>เว้นว่างได้หากไม่จำกัดวันเริ่มหรือวันสิ้นสุด</p>
                        @endif
                        @php
                            $start = $item->starts_at?->setTimezone($zone)->format('Y-m-d');
                            $end = $item->ends_at?->setTimezone($zone)->format('Y-m-d');
                        @endphp
                        <div class="grid gap-4 sm:grid-cols-2">
                            <label>วันเริ่มต้น
                                <input type="date" name="starts_at" @required($section === 'challenges') value="{{ $rulesLocked ? $start : old('starts_at', $start) }}">
                            </label>
                            <label @if ($section === 'challenges' && !$rulesLocked) x-cloak x-show="period === 'custom'" @endif>วันสิ้นสุด
                                <input type="date" name="ends_at" value="{{ $rulesLocked ? $end : old('ends_at', $end) }}"
                                    @if ($section === 'challenges') x-bind:required="period === 'custom'" x-bind:disabled="period !== 'custom'" @endif>
                            </label>
                        </div>
                    </fieldset>
                @else
                    <section class="project-card gap-4">
                        <h2 class="flex items-center gap-2">
                            <flux:icon.adjustments-horizontal class="size-5 text-brand-600 dark:text-brand-300" />
                            {{ $section === 'badges' ? 'เกณฑ์รับเหรียญ' : 'การแสดงผล' }}
                        </h2>
                        @if ($section === 'badges')
                            <x-project-select label="เกณฑ์สะสมตลอดโครงการ" name="metric" :options="$badgeMetrics" :value="$item->rule_configuration['metric'] ?? null" />
                            <label>เป้าหมาย
                                <input name="target" type="number" required min="1" max="1000000000" value="{{ old('target', $item->rule_configuration['target'] ?? null) }}">
                            </label>
                        @endif
                        <div class="rounded-xl bg-brand-50 p-4 dark:bg-brand-950">
                            <label class="flex! min-h-11 items-center gap-2!">
                                <input type="hidden" name="is_active" value="0">
                                <input type="checkbox" name="is_active" class="size-5 accent-brand-700" value="1" @checked(old('is_active', $item->is_active ?? true))>
                                เปิดใช้งาน{{ $label }}
                            </label>
                            <p>{{ $section === 'categories' ? 'เมื่อปิดหมวดหมู่ สมาชิกจะเข้าร่วมกิจกรรมในหมวดนี้ไม่ได้' : 'เมื่อปิดใช้งาน ระบบจะหยุดมอบเหรียญนี้ให้สมาชิก' }}</p>
                        </div>
                    </section>
                @endif
            </div>

            <div class="flex items-center justify-end gap-4 lg:col-span-2">
                <a href="{{ $back }}" class="project-link">ยกเลิก</a>
                <button class="project-button"><flux:icon.check class="size-5" /> บันทึก{{ $label }}</button>
            </div>
        </form>
    @endif
</x-project-page>
