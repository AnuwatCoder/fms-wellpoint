<x-project-page title="ส่งการแจ้งเตือน" admin>
    <form class="project-card" method="post" action="{{ route('admin.broadcast.send') }}" x-data="{ audience: 'department' }">
        @csrf
        <label>กลุ่มผู้รับ
            <select name="audience" x-model="audience">
                <option value="department">เฉพาะหน่วยงาน</option><option value="all">ทุกบัญชีที่อนุมัติและเปิดใช้งาน</option>
            </select>
        </label>
        <label x-show="audience === 'department'">หน่วยงาน
            <select name="department_id" x-bind:required="audience === 'department'">
                <option value="">เลือกหน่วยงาน</option>
                @foreach($departments as $department)<option value="{{ $department->id }}">{{ $department->name }}</option>@endforeach
            </select>
        </label>
        <label>ข้อความ<textarea name="message" required rows="4" maxlength="500">{{ old('message') }}</textarea></label>
        <p>ส่งทันทีผ่านช่องทางที่สมาชิกเปิดรับข่าวสารโครงการ</p>
        <label class="flex! items-center gap-2!"><input required type="checkbox" value="1" name="confirm">ตรวจสอบกลุ่มผู้รับและข้อความแล้ว</label>
        <button class="project-button">ส่งการแจ้งเตือน</button>
    </form>
</x-project-page>
