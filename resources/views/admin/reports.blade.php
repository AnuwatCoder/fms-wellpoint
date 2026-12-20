<x-project-page title="รายงานและสถิติ" admin>
    <section class="project-card">
        <form class="grid items-end gap-3 sm:grid-cols-2 lg:grid-cols-4">
            <label>แสดงผล<select name="group"><option value="member">รายบุคคล</option><option value="department" @selected($filters['group']==='department')>รวมรายหน่วยงาน</option></select></label>
            <label>ตั้งแต่<input type="date" name="from" required value="{{ $filters['from'] }}"></label>
            <label>ถึงวันที่<input type="date" name="to" required value="{{ $filters['to'] }}"></label>
            <button class="project-button">แสดงรายงาน</button>
        </form>
        <p>รวมบัญชีที่อนุมัติและเปิดใช้งานตามสังกัดปัจจุบัน นับก้าวและคะแนนตามวันที่กิจกรรม ยอดสะสมสุทธิรวมรายการปรับคะแนน แยกยอดใช้แลกออกต่างหาก</p>
        @can('reports.export')
            <div class="flex flex-wrap gap-4">
                <a class="project-link" href="{{ route('admin.reports.export',['format'=>'excel',...$filters]) }}"><flux:icon.document-arrow-down class="size-5" />ดาวน์โหลด Excel</a>
                <a class="project-link" target="_blank" rel="noopener" href="{{ route('admin.reports.export',['format'=>'print',...$filters]) }}">พิมพ์ / บันทึก PDF</a>
            </div>
        @endcan
    </section>
    <section class="project-card min-w-0">
        <h2>{{ number_format($items->total()) }} รายการ</h2>
        <div class="overflow-x-auto">@include('admin.report-table')</div>
        {{ $items->links() }}
    </section>
</x-project-page>
