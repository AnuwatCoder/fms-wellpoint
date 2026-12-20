<x-project-page title="ตรวจสอบความผิดปกติ" admin>
    <section class="project-card">
        <h2>หลักฐานจำนวนก้าวรอตรวจ · {{ $steps->total() }}</h2>
        <p>ตรวจสอบภาพที่คล้ายกันและจำนวนก้าวที่ผิดปกติก่อนตัดสินผล</p>
        @forelse($steps as $item)
            <div class="flex flex-wrap items-center justify-between gap-2 border-t pt-3 dark:border-slate-700">
                <div><strong>#{{ $item->id }} · {{ $item->user->name }}</strong><p>{{ $item->evidence_date->format('d/m/Y') }} · ความเสี่ยง{{ $item->risk_level->value==='high' ? 'สูง' : 'ปานกลาง' }} ({{ $item->risk_score }})</p></div>
                @can('evidences.review')<a class="project-link" href="{{ route('admin.evidences',['risk'=>$item->risk_level->value,'search'=>$item->user->name]) }}">ตรวจหลักฐาน</a>@endcan
            </div>
        @empty
            <p>ไม่มีหลักฐานที่ต้องตรวจเป็นพิเศษ</p>
        @endforelse
        {{ $steps->links() }}
    </section>
    <section id="activities" class="project-card">
        <h2>หลักฐานกิจกรรมรอตรวจ · {{ $activities->total() }}</h2>
        @forelse($activities as $item)
            <div class="flex flex-wrap items-center justify-between gap-2 border-t pt-3 dark:border-slate-700">
                <div><strong>#{{ $item->id }} · {{ $item->user->name }}</strong><p>{{ $item->activity?->name }} · {{ $item->risk_level==='high' ? 'พบภาพซ้ำ' : 'ความเสี่ยงปานกลาง' }}</p></div>
                @can('activities.manage')<a class="project-link" href="{{ route('project.admin',['section'=>'activities','tab'=>'reviews','q'=>$item->user->name,'filter'=>$item->risk_level]) }}">ตรวจผลกิจกรรม</a>@endcan
            </div>
        @empty
            <p>ไม่มีหลักฐานที่ต้องตรวจเป็นพิเศษ</p>
        @endforelse
        {{ $activities->links() }}
    </section>
</x-project-page>
