<x-layouts::auth title="ทดลองใช้งาน WellPoint">
    <div class="flex flex-col gap-6">
        <x-auth-header title="ทดลองใช้งาน WellPoint" description="โหมดจำลองบนเครื่องนี้ ใช้งานได้โดยไม่ต้องเชื่อมต่อ PSU SSO" />

        <x-auth-session-status class="text-center" :status="session('status')" :variant="session('status_variant', 'success')" />

        <form method="POST" action="{{ route('auth.demo') }}" class="flex flex-col gap-3">
            @csrf
            <flux:button type="submit" name="account" value="staff" variant="primary" icon="user-round" class="min-h-11 w-full justify-center">
                เข้าสู่ระบบด้วยบัญชีพนักงานจำลอง
            </flux:button>
            <flux:button type="submit" name="account" value="super-admin" icon="shield-check" class="min-h-11 w-full justify-center">
                เข้าสู่ระบบเป็น Super Admin
            </flux:button>
        </form>

        <p class="text-center text-sm text-slate-600 dark:text-slate-300">
            ใช้ข้อมูลสมมติเท่านั้น การแก้ไขจะบันทึกในฐานข้อมูลบนเครื่องนี้
        </p>
    </div>
</x-layouts::auth>
