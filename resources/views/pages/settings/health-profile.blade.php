<x-layouts::auth title="ข้อมูลสุขภาพ">
    <x-auth-header
        :title="$firstVisit ? 'ตั้งค่าโปรไฟล์สุขภาพ' : 'แก้ไขข้อมูลสุขภาพ'"
        :description="$demoAccount
            ? 'กรุณาใช้ข้อมูลสมมติ ผู้ใช้บัญชีจำลองเดียวกันดูข้อมูลนี้ได้'
            : ($firstVisit ? 'กรอกข้อมูลให้ครบก่อนเริ่มใช้งาน แก้ไขได้ภายหลังที่หน้าโปรไฟล์' : 'อัปเดตข้อมูลให้ตรงกับปัจจุบัน')"
    />

    <form method="POST" action="{{ route('health-profile.update') }}" class="flex flex-col gap-5">
        @csrf
        @method('PUT')

        <flux:input
            name="leaderboard_alias" label="นามแฝง" autocomplete="nickname"
            :value="old('leaderboard_alias', $profile?->leaderboard_alias)"
            description="ใช้แสดงในอันดับสุขภาพเมื่อเข้าร่วมและไม่ได้เลือกแสดงชื่อจริง"
            placeholder="เช่น นักเดินยามเช้า" maxlength="40" required
        />

        <div class="grid grid-cols-2 gap-3">
            <flux:input
                name="weight_kg" label="น้ำหนัก (กก.)" type="number" inputmode="decimal"
                :value="old('weight_kg', $profile?->weight_kg)"
                placeholder="เช่น 60.5" min="1" max="1000" step="0.01" required
            />
            <flux:input
                name="height_cm" label="ส่วนสูง (ซม.)" type="number" inputmode="decimal"
                :value="old('height_cm', $profile?->height_cm)"
                placeholder="เช่น 165" min="1" max="300" step="0.01" required
            />
        </div>

        <flux:input
            name="age" label="อายุ (ปี)" type="number" inputmode="numeric"
            :value="old('age', $profile?->age)"
            placeholder="เช่น 30" min="1" max="120" step="1" required
        />

        <div class="flex items-start gap-2 text-sm leading-6 text-slate-600 dark:text-slate-300">
            <flux:icon.shield-check class="mt-0.5 size-5 shrink-0 text-brand-700 dark:text-brand-300" />
            <p>น้ำหนัก ส่วนสูง และอายุจะไม่แสดงในอันดับสุขภาพ</p>
        </div>

        <flux:button type="submit" variant="primary" class="min-h-11 w-full justify-center">
            {{ $firstVisit ? 'บันทึกและเริ่มใช้งาน' : 'บันทึกการเปลี่ยนแปลง' }}
        </flux:button>
    </form>

    @if ($firstVisit)
        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <flux:button type="submit" variant="ghost" class="w-full">ออกจากระบบ</flux:button>
        </form>
    @else
        <flux:link :href="route('profile.edit')" class="text-center text-sm">กลับไปหน้าโปรไฟล์</flux:link>
    @endif
</x-layouts::auth>
