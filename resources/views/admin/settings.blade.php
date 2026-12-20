<x-project-page :title="$period ? 'จัดการรอบโครงการ' : 'ตั้งค่าทั่วไป'" admin>
    <form class="project-card" method="post" action="{{ route($period ? 'admin.period.save' : 'admin.settings.save') }}">
        @csrf
        @if($period)
            <h2>รอบโครงการปัจจุบัน</h2>
            <p>แสดงช่วงนี้ในหน้ากติกาและใช้เป็นช่วงเริ่มต้นของรายงาน กิจกรรมและเกณฑ์คะแนนใช้วันที่ที่กำหนดไว้ในแต่ละรายการ</p>
            <label>ปีโครงการ พ.ศ.<input name="year" type="number" value="{{ old('year',$project['year']) }}" min="2400" max="3000" required></label>
            <div class="grid gap-3 sm:grid-cols-2">
                <label>วันเริ่มโครงการ<input name="start" type="date" value="{{ old('start',$project['start']) }}" required></label>
                <label>วันสิ้นสุดโครงการ<input name="end" type="date" value="{{ old('end',$project['end']) }}" required></label>
            </div>
        @else
            <label>ชื่อโครงการ<input name="name" value="{{ old('name',$project['name']) }}" maxlength="80" required></label>
            <label>เป้าหมายก้าวต่อวันสำหรับผู้สมัครใหม่<input name="goal" type="number" min="100" max="{{ config('wellpoint.evidence.max_steps') }}" value="{{ old('goal',$project['goal']) }}" required></label>
        @endif
        <button class="project-button">บันทึกการตั้งค่า</button>
    </form>
</x-project-page>
