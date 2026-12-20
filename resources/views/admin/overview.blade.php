<x-project-page title="ภาพรวมผู้ดูแลระบบ" admin>
    <x-slot:actions><a class="project-link" href="{{ route('admin.reports') }}">ดูรายงานและสถิติ <flux:icon.arrow-right class="size-4" /></a></x-slot:actions>
    <x-project-metrics :items="['ผู้เข้าร่วมที่อนุมัติแล้ว'=>$members,'ผู้มีก้าววันนี้'=>$stats['activeMembers'],'คะแนนสุทธิที่ให้วันนี้'=>$stats['pointsToday'],'หลักฐานอนุมัติวันนี้'=>$stats['approvedToday'],'ก้าวเสี่ยงสูงรอตรวจ'=>$stats['highRisk'],'คำร้องที่ยังไม่ปิด'=>$tickets]" />
    <section class="project-card">
        <h2>งานรอดำเนินการ</h2>
        @foreach([
            ['users.manage','ผู้สมัครรออนุมัติ',$pending,route('admin.participants.index',['status'=>'pending'])],
            ['evidences.review','หลักฐานจำนวนก้าว',$stats['pending'],route('admin.evidences')],
            ['activities.manage','หลักฐานกิจกรรม',$activities,route('project.admin',['section'=>'activities','tab'=>'reviews'])],
            ['users.manage','คำร้องแจ้งปัญหา',$tickets,route('admin.tickets')],
        ] as [$permission,$label,$count,$href])
            @can($permission)
                <a href="{{ $href }}" class="project-link justify-between border-t pt-2 dark:border-slate-700">
                    {{ $label }}<span class="project-tag">{{ number_format($count) }} รายการ <flux:icon.chevron-right class="size-4" /></span>
                </a>
            @endcan
        @endforeach
    </section>
</x-project-page>
