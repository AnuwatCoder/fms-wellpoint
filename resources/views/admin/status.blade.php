<x-project-page title="สถานะระบบ" admin>
    <section class="project-card">
        <h2>{{ $health['ok'] ? 'ผ่านการตรวจสอบพื้นฐาน' : 'พบรายการที่ต้องตรวจสอบ' }}</h2>
        @foreach($health['checks'] as $key=>$passed)
            <div class="flex justify-between gap-2 border-t pt-3 dark:border-slate-700">
                <span>{{ ['database'=>'ฐานข้อมูล','schema'=>'โครงสร้างข้อมูล','file_cleanup'=>'การล้างไฟล์','roles'=>'บทบาท','queue_age'=>'เวลารอในคิว','jobs'=>'การประมวลผลงาน','cache'=>'แคช','private_storage'=>'พื้นที่เก็บข้อมูลส่วนตัว','assets'=>'ไฟล์หน้าเว็บ'][$key] ?? $key }}</span>
                <strong @class(['text-rose-600'=>!$passed])>{{ $passed ? 'ปกติ' : 'ตรวจสอบ' }}</strong>
            </div>
        @endforeach
    </section>
    <section class="project-card">
        <h2>งานเบื้องหลัง</h2>
        @foreach($health['counts'] as $key=>$value)
            <p>{{ ['pending_reviews'=>'คำขอรอตรวจ','pending_files'=>'ไฟล์รอลบ','queued'=>'งานในคิว','failed_jobs'=>'งานที่ล้มเหลว','scheduler_age_seconds'=>'ตัวตั้งเวลาทำงานล่าสุด (วินาทีก่อน)','worker_age_seconds'=>'ตัวประมวลผลทำงานล่าสุด (วินาทีก่อน)','progress_age_seconds'=>'อัปเดตภารกิจล่าสุด (วินาทีก่อน)'][$key] ?? $key }} · {{ $value ?? 'ไม่มีข้อมูล' }}</p>
        @endforeach
    </section>
</x-project-page>
