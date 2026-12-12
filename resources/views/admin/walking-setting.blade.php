<x-project-page title="ตั้งค่าการเดิน" admin>
    <section class="rounded-3xl bg-linear-to-br from-brand-800 to-brand-600 p-5 text-white shadow-lg shadow-brand-950/10 sm:p-7">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div class="max-w-2xl">
                <p class="text-sm font-semibold text-brand-100">ระบบนับก้าวสด</p>
                <h2 class="mt-1 text-xl font-bold">ควบคุมการเริ่มเดินของสมาชิก</h2>
                <p class="mt-2 text-sm leading-6 text-brand-50">เปิดหรือปิดปุ่มเริ่มเดินได้ทันที โดยไม่กระทบการส่งหลักฐานจำนวนก้าว</p>
            </div>
            <flux:badge :color="$walkingEnabled ? 'green' : 'amber'" size="lg">
                {{ $walkingEnabled ? 'เปิดใช้งานอยู่' : 'ปิดใช้งานอยู่' }}
            </flux:badge>
        </div>
    </section>

    <form method="POST" action="{{ route('admin.walking-setting.update') }}" class="project-card gap-5">
        @csrf
        @method('PUT')

        <fieldset class="grid gap-3">
            <legend class="mb-1 text-lg font-bold">สถานะการเริ่มเดิน</legend>

            <label class="flex cursor-pointer items-start gap-3 rounded-2xl bg-brand-50 p-4 ring-1 ring-inset ring-brand-100 transition has-checked:bg-brand-100 has-checked:ring-brand-400 dark:bg-brand-950/35 dark:ring-brand-900 dark:has-checked:bg-brand-950 dark:has-checked:ring-brand-500">
                <input type="radio" name="enabled" value="1" class="mt-1 size-4 accent-brand-600" @checked(old('enabled', $walkingEnabled) === true || old('enabled') === '1')>
                <span>
                    <strong class="block text-brand-900 dark:text-brand-100">เปิดให้สมาชิกเริ่มเดิน</strong>
                    <span class="mt-1 block text-sm leading-6 text-slate-600 dark:text-slate-300">สมาชิกเข้าใช้งานหน้านับก้าวสดและซิงก์ Walking Session ได้ตามปกติ</span>
                </span>
            </label>

            <label class="flex cursor-pointer items-start gap-3 rounded-2xl bg-slate-50 p-4 ring-1 ring-inset ring-slate-200 transition has-checked:bg-amber-50 has-checked:ring-amber-400 dark:bg-slate-950/50 dark:ring-slate-800 dark:has-checked:bg-amber-950/35 dark:has-checked:ring-amber-600">
                <input type="radio" name="enabled" value="0" class="mt-1 size-4 accent-amber-600" @checked(old('enabled', $walkingEnabled) === false || old('enabled') === '0')>
                <span>
                    <strong class="block text-slate-900 dark:text-white">ปิดการเริ่มเดินชั่วคราว</strong>
                    <span class="mt-1 block text-sm leading-6 text-slate-600 dark:text-slate-300">สมาชิกจะเข้าใช้งานหน้านับก้าวสดหรือซิงก์เซสชันใหม่ไม่ได้ แต่ยังส่งหลักฐานจำนวนก้าวได้</span>
                </span>
            </label>
        </fieldset>

        <div class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 pt-5 dark:border-slate-800">
            <p class="flex max-w-xl items-start gap-2 text-sm leading-6 text-slate-500 dark:text-slate-400">
                <flux:icon.shield-check class="mt-0.5 size-5 shrink-0 text-brand-600 dark:text-brand-300" />
                ระบบตรวจสอบสถานะฝั่งเซิร์ฟเวอร์ด้วย จึงไม่สามารถข้ามการปิดใช้งานด้วย URL โดยตรงได้
            </p>
            <flux:button type="submit" variant="primary">บันทึกสถานะ</flux:button>
        </div>
    </form>
</x-project-page>
