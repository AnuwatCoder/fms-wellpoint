<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-[radial-gradient(circle_at_top,_#ecfdf5_0,_#f8fafc_34rem)] text-slate-900 dark:bg-[radial-gradient(circle_at_top,_#134e4a_0,_#020617_32rem)] dark:text-slate-100">
        <flux:sidebar sticky collapsible="mobile" class="border-e border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
            <flux:sidebar.header>
                <x-app-logo :sidebar="true" href="{{ route('dashboard') }}" wire:navigate />
                <flux:sidebar.collapse class="lg:hidden" />
            </flux:sidebar.header>

            <flux:sidebar.nav>
                <flux:sidebar.group heading="เมนูหลัก" class="grid">
                    <flux:sidebar.item icon="house" :href="route('dashboard')" :current="request()->routeIs('dashboard')" wire:navigate>
                        หน้าหลัก
                    </flux:sidebar.item>
                    @can('steps.submit')
                        <flux:sidebar.item icon="footprints" :href="route('steps.walking')" :current="request()->routeIs('steps.walking*')" wire:navigate>
                            นับก้าวสด
                        </flux:sidebar.item>
                        <flux:sidebar.item icon="smartphone" :href="route('steps.evidence')" :current="request()->routeIs('steps.evidence*')" wire:navigate>
                            ส่งหลักฐานจำนวนก้าว
                        </flux:sidebar.item>
                    @endcan
                    <flux:sidebar.item icon="activity" disabled>กิจกรรมสุขภาพ <span class="ms-auto text-xs">Phase 4</span></flux:sidebar.item>
                    @can('leaderboard.view')
                        <flux:sidebar.item icon="trophy" :href="route('leaderboard')" :current="request()->routeIs('leaderboard')" wire:navigate>
                            อันดับ
                        </flux:sidebar.item>
                    @endcan
                </flux:sidebar.group>

                @can('evidences.review')
                    <flux:sidebar.group heading="ผู้ดูแลระบบ" class="grid">
                        <flux:sidebar.item icon="shield-check" :href="route('admin.evidences')" :current="request()->routeIs('admin.evidences*')" wire:navigate>
                            ตรวจสอบหลักฐาน
                        </flux:sidebar.item>
                    </flux:sidebar.group>
                @endcan

                <flux:sidebar.group heading="บัญชี" class="grid">
                    <flux:sidebar.item icon="user-round" :href="route('profile.edit')" :current="request()->routeIs('profile.*')" wire:navigate>
                        โปรไฟล์
                    </flux:sidebar.item>
                    <flux:sidebar.item icon="shield-check" :href="route('security.edit')" :current="request()->routeIs('security.*')" wire:navigate>
                        ความปลอดภัย
                    </flux:sidebar.item>
                </flux:sidebar.group>
            </flux:sidebar.nav>

            <flux:spacer />

            <div class="mx-3 mb-3 rounded-2xl border border-brand-100 bg-brand-50 p-3 text-sm text-brand-900 dark:border-brand-900 dark:bg-brand-950/50 dark:text-brand-100">
                <div class="flex items-center gap-2 font-semibold"><flux:icon.heart-pulse class="size-4" /> Smart Health Bank</div>
                <p class="mt-1 text-xs leading-5 text-brand-700 dark:text-brand-300">โครงการส่งเสริมสุขภาวะ คณะวิทยาการจัดการ ม.อ. ปี 2570</p>
            </div>

            <x-desktop-user-menu class="hidden lg:block" :name="auth()->user()->name" />
        </flux:sidebar>

        <flux:header class="sticky top-0 z-30 border-b border-white/60 bg-white/75 px-3 shadow-[0_8px_30px_-22px_rgba(15,23,42,0.65)] backdrop-blur-xl lg:hidden dark:border-slate-800/80 dark:bg-slate-950/75">
            <div class="flex min-w-0 items-center gap-1">
                <flux:sidebar.toggle class="lg:hidden" icon="bars-2" inset="left" />
                <a href="{{ route('dashboard') }}" wire:navigate class="flex min-w-0 items-center gap-2 rounded-xl px-1.5 py-1">
                    <span class="flex size-8 shrink-0 items-center justify-center rounded-xl bg-brand-600 text-white shadow-sm shadow-brand-600/25">
                        <x-app-logo-icon class="size-4.5" />
                    </span>
                    <span class="truncate text-sm font-bold tracking-tight text-slate-950 dark:text-white">WellPoint</span>
                </a>
            </div>

            <flux:spacer />

            <flux:dropdown position="top" align="end">
                <flux:profile
                    :initials="auth()->user()->initials()"
                    icon-trailing="chevron-down"
                />

                <flux:menu>
                    <flux:menu.radio.group>
                        <div class="p-0 text-sm font-normal">
                            <div class="flex items-center gap-2 px-1 py-1.5 text-start text-sm">
                                <flux:avatar
                                    :name="auth()->user()->name"
                                    :initials="auth()->user()->initials()"
                                />

                                <div class="grid flex-1 text-start text-sm leading-tight">
                                    <flux:heading class="truncate">{{ auth()->user()->name }}</flux:heading>
                                    <flux:text class="truncate">{{ auth()->user()->email }}</flux:text>
                                </div>
                            </div>
                        </div>
                    </flux:menu.radio.group>

                    <flux:menu.separator />

                    <flux:menu.radio.group>
                        <flux:menu.item :href="route('profile.edit')" icon="cog" wire:navigate>
                            ตั้งค่าบัญชี
                        </flux:menu.item>
                    </flux:menu.radio.group>

                    <flux:menu.separator />

                    <form method="POST" action="{{ route('logout') }}" class="w-full">
                        @csrf
                        <flux:menu.item
                            as="button"
                            type="submit"
                            icon="arrow-right-start-on-rectangle"
                            class="w-full cursor-pointer"
                            data-test="logout-button"
                        >
                            ออกจากระบบ
                        </flux:menu.item>
                    </form>
                </flux:menu>
            </flux:dropdown>
        </flux:header>

        {{ $slot }}

        <nav aria-label="เมนูหลักบนมือถือ" class="fixed inset-x-3 bottom-[max(0.75rem,env(safe-area-inset-bottom))] z-40 grid grid-cols-4 rounded-[1.65rem] border border-white/80 bg-white/88 p-1.5 shadow-[0_18px_55px_-18px_rgba(15,23,42,0.48)] backdrop-blur-xl lg:hidden dark:border-slate-700/80 dark:bg-slate-900/88">
            <a href="{{ route('dashboard') }}" wire:navigate @class(['group flex min-h-14 flex-col items-center justify-center gap-0.5 rounded-[1.25rem] text-[0.68rem] font-semibold transition', 'bg-brand-50 text-brand-700 shadow-sm dark:bg-brand-950/70 dark:text-brand-300' => request()->routeIs('dashboard'), 'text-slate-500 hover:bg-slate-50 hover:text-slate-900 dark:text-slate-400 dark:hover:bg-slate-800 dark:hover:text-white' => ! request()->routeIs('dashboard')]) @if(request()->routeIs('dashboard')) aria-current="page" @endif>
                <flux:icon.house class="size-5 transition group-active:scale-90" />
                หน้าหลัก
            </a>
            @can('steps.submit')
                <a href="{{ route('steps.walking') }}" wire:navigate @class(['group flex min-h-14 flex-col items-center justify-center gap-0.5 rounded-[1.25rem] text-[0.68rem] font-semibold transition', 'bg-brand-50 text-brand-700 shadow-sm dark:bg-brand-950/70 dark:text-brand-300' => request()->routeIs('steps.*'), 'text-slate-500 hover:bg-slate-50 hover:text-slate-900 dark:text-slate-400 dark:hover:bg-slate-800 dark:hover:text-white' => ! request()->routeIs('steps.*')]) @if(request()->routeIs('steps.*')) aria-current="page" @endif>
                    <flux:icon.footprints class="size-5 transition group-active:scale-90" />
                    การเดิน
                </a>
            @else
                <span aria-disabled="true" class="flex min-h-14 flex-col items-center justify-center gap-0.5 rounded-[1.25rem] text-[0.68rem] text-slate-300 dark:text-slate-700"><flux:icon.footprints class="size-5" />การเดิน</span>
            @endcan
            @can('leaderboard.view')
                <a href="{{ route('leaderboard') }}" wire:navigate @class(['group flex min-h-14 flex-col items-center justify-center gap-0.5 rounded-[1.25rem] text-[0.68rem] font-semibold transition', 'bg-brand-50 text-brand-700 shadow-sm dark:bg-brand-950/70 dark:text-brand-300' => request()->routeIs('leaderboard'), 'text-slate-500 hover:bg-slate-50 hover:text-slate-900 dark:text-slate-400 dark:hover:bg-slate-800 dark:hover:text-white' => ! request()->routeIs('leaderboard')]) @if(request()->routeIs('leaderboard')) aria-current="page" @endif>
                    <flux:icon.trophy class="size-5 transition group-active:scale-90" />
                    อันดับ
                </a>
            @else
                <span aria-disabled="true" class="flex min-h-14 flex-col items-center justify-center gap-0.5 rounded-[1.25rem] text-[0.68rem] text-slate-300 dark:text-slate-700"><flux:icon.trophy class="size-5" />อันดับ</span>
            @endcan
            <a href="{{ route('profile.edit') }}" wire:navigate @class(['group flex min-h-14 flex-col items-center justify-center gap-0.5 rounded-[1.25rem] text-[0.68rem] font-semibold transition', 'bg-brand-50 text-brand-700 shadow-sm dark:bg-brand-950/70 dark:text-brand-300' => request()->routeIs('profile.*', 'security.*'), 'text-slate-500 hover:bg-slate-50 hover:text-slate-900 dark:text-slate-400 dark:hover:bg-slate-800 dark:hover:text-white' => ! request()->routeIs('profile.*', 'security.*')]) @if(request()->routeIs('profile.*', 'security.*')) aria-current="page" @endif>
                <flux:icon.user-round class="size-5 transition group-active:scale-90" />
                โปรไฟล์
            </a>
        </nav>

        @persist('toast')
            <flux:toast.group>
                <flux:toast />
            </flux:toast.group>
        @endpersist

        <x-pwa-status />

        @fluxScripts
    </body>
</html>
