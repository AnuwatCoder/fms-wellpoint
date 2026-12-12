<x-layouts::auth title="เข้าสู่ระบบ WellPoint">
    <div class="flex flex-col gap-6">
        <x-auth-header title="เข้าสู่ระบบ WellPoint" description="ใช้บัญชีองค์กรของคุณเพื่อเข้าใช้งานอย่างปลอดภัย" />

        <x-auth-session-status class="text-center" :status="session('status')" :variant="session('status_variant', 'success')" />

        <div class="rounded-2xl border border-brand-100 bg-brand-50/70 p-4 dark:border-brand-900 dark:bg-teal-950/40">
            <div class="flex items-start gap-3">
                <span class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-brand-600 text-white shadow-sm dark:bg-brand-500 dark:text-slate-950">
                    <flux:icon.shield-check class="size-5" />
                </span>
                <div>
                    <p class="font-semibold text-slate-900 dark:text-white">บัญชีเดียวสำหรับ WellPoint</p>
                    <p class="mt-1 text-sm leading-6 text-slate-600 dark:text-slate-300">
                        สมัครสมาชิกหรือเข้าสู่ระบบผ่าน Authentik โดยไม่ต้องสร้างรหัสผ่านแยกใน WellPoint
                    </p>
                </div>
            </div>
        </div>

        <flux:button
            :href="route('authentik.redirect')"
            variant="primary"
            icon:trailing="arrow-right"
            class="w-full justify-center"
            data-test="authentik-login-button"
        >
            เข้าสู่ระบบหรือสมัครสมาชิกด้วย Authentik
        </flux:button>

        <p class="text-center text-xs leading-5 text-slate-500 dark:text-slate-400">
            ชื่อ อีเมล รหัสผ่าน และการยืนยันตัวตนหลายขั้นตอนจัดการโดย Authentik ขององค์กร
        </p>
    </div>
</x-layouts::auth>
