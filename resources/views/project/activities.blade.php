@use('App\Services\ActivityService')
<x-project-page title="กิจกรรมสุขภาพ">
    <section class="health-card">
        <div class="health-heading text-brand-700 dark:text-brand-300"><flux:icon.footprints class="size-5"/>ก้าวที่ยืนยันแล้ววันนี้</div>
        <div class="mt-2 text-4xl font-bold tabular-nums">{{ number_format($steps) }} <span class="text-base font-medium text-slate-500 dark:text-slate-400">ก้าว</span></div>
        @can('steps.submit')
            <a class="project-link mt-1" href="{{ route('steps.evidence') }}">ส่งหลักฐานจำนวนก้าว <flux:icon.arrow-right class="size-4"/></a>
        @endcan
    </section>
    @can('activities.manage')
        <x-admin-shortcut :href="route('project.admin', 'activities')">จัดกิจกรรมและตรวจผล</x-admin-shortcut>
    @endcan
    <h2 class="text-lg font-bold">กิจกรรมที่เปิดอยู่</h2>
    <div class="grid gap-4 md:grid-cols-2">
        @forelse($activities as $activity)
            <article id="activity-{{ $activity->id }}" class="project-card scroll-mt-20 target:ring-2 target:ring-brand-500">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <span class="project-tag">{{ $activity->category->name }}</span>
                    <strong class="text-amber-700 dark:text-amber-300">+{{ number_format($activity->points) }} WellPoint</strong>
                </div>
                <h3>{{ $activity->name }}</h3>
                @if($activity->description)<p>{{ $activity->description }}</p>@endif
                <p>{{ ActivityService::MODES[$activity->evidence_type] }} · {{ ActivityService::FREQUENCIES[$activity->frequency] }} · {{ ActivityService::APPROVALS[$activity->approval_mode] }}</p>
                @if($activity->maximum_points)<p>รวมสูงสุด {{ $activity->maximum_points }} คะแนนต่อคน</p>@endif
                @if($activity->ends_at)<p>ถึง {{ $activity->ends_at->setTimezone(config('wellpoint.display_timezone'))->format('d/m/Y') }}</p>@endif
                @can('activities.submit')
                    <form class="grid min-w-0 gap-3" method="post" enctype="multipart/form-data" action="{{ route('activities.submit',$activity) }}">
                        @csrf
                        <input type="hidden" name="request_id" value="{{ Str::uuid() }}">
                        @switch($activity->evidence_type)
                            @case('photo')
                                <label>ภาพกิจกรรมส่วนตัว (JPG, PNG, WebP ไม่เกิน 5 MB)
                                    <input type="file" name="photo" required accept="image/jpeg,image/png,image/webp">
                                </label>
                                @break
                            @case('qr_code')
                                <x-code-input />
                                @break
                            @case('step_count')
                                <p>ต้องมีอย่างน้อย {{ number_format($activity->configuration['minimum_steps'] ?? 1) }} ก้าว</p>
                                @break
                        @endswitch
                        <button class="project-button">{{ match ($activity->evidence_type) {
                            'manual_check_in'=>'เช็กอิน', 'admin_confirmation'=>'ขอให้ผู้ดูแลยืนยัน', 'step_count'=>'ใช้ก้าวที่ยืนยันแล้ว', default=>'ส่งหลักฐาน'
                        } }}</button>
                    </form>
                @endcan
            </article>
        @empty
            <div class="project-card md:col-span-2"><p>ยังไม่มีกิจกรรมที่เปิดให้เข้าร่วม</p></div>
        @endforelse
    </div>
    {{ $activities->links() }}
    <section class="project-card scroll-mt-20" id="activity-history">
        <h2>ประวัติกิจกรรม</h2>
        @forelse($history as $entry)
            <div class="border-t border-slate-200 pt-3 dark:border-slate-700">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <strong>{{ $entry->activity->name }}</strong>
                    <span class="project-tag">{{ match($entry->status){'approved'=>'อนุมัติ +'.$entry->submission_data['points'], 'rejected'=>'ไม่ผ่าน',default=>'รอตรวจ'} }}</span>
                </div>
                <p>{{ $entry->submitted_at->setTimezone(config('wellpoint.display_timezone'))->format('d/m/Y H:i') }} {{ $entry->review_note }}</p>
                @if($entry->evidence_path)
                    <a class="project-link" href="{{ URL::temporarySignedRoute('activities.file', now()->addMinutes(10), ['submission'=>$entry->id]) }}">ดูภาพของฉัน</a>
                @endif
            </div>
        @empty
            <p>ยังไม่มีประวัติการเข้าร่วม</p>
        @endforelse
        {{ $history->links() }}
    </section>
</x-project-page>
