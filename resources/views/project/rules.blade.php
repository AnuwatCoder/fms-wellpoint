<x-project-page title="กติกาและเกณฑ์คะแนน">
    <section class="project-card">
        <h2>{{ $project['name'] }} ปี {{ $project['year'] }}</h2>
        <p>รอบโครงการ {{ $project['start'] }} ถึง {{ $project['end'] }}</p>
        <h3>คะแนนเดินต่อวันตามเกณฑ์ที่ใช้วันนี้</h3>
        <p>นับจากจำนวนก้าวที่ยืนยันแล้ว ใช้เกณฑ์ที่มีจำนวนก้าวขั้นต่ำสูงสุดที่ทำได้ เมื่อขยับระดับจะได้รับเฉพาะส่วนต่าง</p>
        @forelse($rules as $rule)
            <div class="flex justify-between gap-3 border-t pt-3 dark:border-slate-700">
                <span>{{ number_format($rule->minimum_value) }}{{ $rule->maximum_value === null ? ' ขึ้นไป' : ' – '.number_format($rule->maximum_value) }} ก้าว</span>
                <strong>{{ min($rule->points,$rule->daily_cap ?? $rule->points) }} คะแนน</strong>
            </div>
        @empty
            <p>ยังไม่มีเกณฑ์ที่เปิดใช้งานในวันนี้</p>
        @endforelse
        {{ $rules->links() }}
    </section>
    <section class="project-card">
        <h2>กิจกรรมและรางวัล</h2>
        <p>ตรวจวิธีส่งหลักฐานและจำนวนครั้งที่ร่วมได้ในแต่ละกิจกรรม คะแนนจะเข้าหลังอนุมัติ เมื่อแลกรางวัลต้องมีคะแนนเพียงพอและมีของเหลือ แสดง QR จากประวัติการแลกก่อนหมดอายุที่จุดรับของ</p>
        @can('rewards.view')<a class="project-link" href="{{ route('rewards.index') }}">ดูรางวัลที่เปิดแลก</a>@endcan
    </section>
</x-project-page>
