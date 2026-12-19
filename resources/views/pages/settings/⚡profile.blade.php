<?php

use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Profile settings')] class extends Component
{
}; ?>

<section class="w-full">
    @include('partials.settings-heading')

    <flux:heading level="2" class="sr-only">ข้อมูลบัญชี</flux:heading>

    <x-pages::settings.layout heading="โปรไฟล์" subheading="ข้อมูลบัญชีนี้จัดการโดย Authentik ขององค์กร">
        <div class="my-6 space-y-6">
            @if (session('health_profile_saved'))
                <x-auth-session-status status="บันทึกข้อมูลสุขภาพแล้ว" />
            @endif

            <flux:button :href="route('health-profile.edit')" icon="heart-pulse" class="w-full">
                แก้ไขนามแฝงและข้อมูลสุขภาพ
            </flux:button>

            <div class="rounded-2xl border border-brand-100 bg-brand-50/70 p-4 text-sm leading-6 text-brand-900 dark:border-brand-900 dark:bg-teal-950/40 dark:text-brand-100">
                ชื่อ อีเมล รหัสผ่าน และการยืนยันตัวตนหลายขั้นตอนจะซิงก์จาก Authentik ทุกครั้งที่เข้าสู่ระบบ หากต้องการแก้ไข กรุณาติดต่อผู้ดูแล Authentik ขององค์กร
            </div>

            <flux:input :value="auth()->user()->name" label="ชื่อ" type="text" readonly />
            <flux:input :value="auth()->user()->email" label="อีเมล" type="email" readonly />

            <div class="flex items-center gap-2 text-sm text-slate-500 dark:text-slate-400">
                <flux:icon.shield-check class="size-4 text-brand-600 dark:text-brand-400" />
                ยืนยันตัวตนผ่าน Authentik
            </div>
        </div>
    </x-pages::settings.layout>
</section>
