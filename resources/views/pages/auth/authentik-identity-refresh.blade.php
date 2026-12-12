<x-layouts::auth title="ยืนยันข้อมูลบัญชีอีกครั้ง">
    <div class="flex flex-col gap-6">
        <x-auth-header title="กรุณาเข้าสู่ระบบอีกครั้ง" description="บัญชีนี้ยังไม่ได้รับข้อมูลยืนยันอีเมลจาก Authentik" />

        <div class="rounded-2xl border border-amber-200 bg-amber-50 p-4 text-sm leading-6 text-amber-900 dark:border-amber-900 dark:bg-amber-950/40 dark:text-amber-100">
            ออกจากระบบแล้วเข้าสู่ระบบด้วย Authentik อีกครั้งเพื่อซิงก์สถานะบัญชี หากยังพบปัญหา กรุณาติดต่อผู้ดูแลระบบ
        </div>

        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <flux:button type="submit" variant="primary" icon:trailing="arrow-right-start-on-rectangle" class="w-full justify-center">
                ออกจากระบบเพื่อเข้าสู่ระบบใหม่
            </flux:button>
        </form>
    </div>
</x-layouts::auth>
