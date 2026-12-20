<x-project-page title="การเชื่อมต่อ Authentik" admin>
    <section class="project-card">
        <h2>{{ $ready ? 'ตั้งค่าการเชื่อมต่อครบแล้ว' : 'การตั้งค่าเซิร์ฟเวอร์ยังไม่ครบ' }}</h2>
        <p>เซิร์ฟเวอร์ · {{ $host ?: 'ยังไม่ได้กำหนด' }}</p>
        <p class="break-all">Callback · {{ $redirect }}</p>
        <p class="break-all">หลังออกจากระบบ · {{ $logout }}</p>
        <p>กำหนดเซิร์ฟเวอร์และข้อมูลรับรองผ่าน AUTHENTIK_BASE_URL, AUTHENTIK_CLIENT_ID และ AUTHENTIK_CLIENT_SECRET ในสภาพแวดล้อมของแอป</p>
    </section>
    <form class="project-card" method="post" action="{{ route('admin.authentik.configure') }}">
        @csrf
        <label>เวลารอเชื่อมต่อ (วินาที)<input type="number" required min="2" max="15" name="http_connect_timeout" value="{{ old('http_connect_timeout',$timeouts['http_connect_timeout']) }}"></label>
        <label>เวลารอคำตอบรวม (วินาที)<input type="number" required min="5" max="30" name="http_timeout" value="{{ old('http_timeout',$timeouts['http_timeout']) }}"></label>
        <button class="project-button">บันทึกเวลาเชื่อมต่อ</button>
    </form>
</x-project-page>
