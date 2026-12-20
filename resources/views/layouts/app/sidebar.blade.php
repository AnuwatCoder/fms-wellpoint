<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">
    <head>
        @include('partials.head')
    </head>
    <body class="health-background min-h-screen">
        <x-loading-screen />

        <flux:sidebar sticky collapsible="mobile" class="border-e border-slate-200/80 bg-white dark:border-slate-800 dark:bg-slate-900">
            <flux:sidebar.header>
                <x-app-logo :sidebar="true" href="{{ route('dashboard') }}" wire:navigate />
                <flux:sidebar.collapse class="lg:hidden" />
            </flux:sidebar.header>

            @php
                $projectInfo = \App\Services\ProjectSettings::current();
                $inSettings = request()->routeIs('admin.settings', 'admin.rules', 'admin.period', 'admin.roles', 'admin.audit', 'admin.privacy', 'admin.status', 'admin.authentik', 'admin.ai.*');
                $inAdmin = request()->routeIs('admin.*', 'project.admin');
                $adminSections = array_filter([
                    'categories' => ['tag', 'หมวดหมู่กิจกรรม'],
                    'activities' => ['clipboard-document-list', 'จัดกิจกรรมและตรวจผล'],
                    'challenges' => ['flag', 'จัดการภารกิจ'],
                    'badges' => ['check-badge', 'จัดการเหรียญ'],
                    'rewards' => ['gift', 'จัดการรางวัลและส่งมอบ'],
                ], fn ($key) => auth()->user()->can(\App\Http\Controllers\ProjectAdminController::SECTIONS[$key][1]), ARRAY_FILTER_USE_KEY);
            @endphp

            <flux:sidebar.nav aria-label="เมนูหลัก" class="gap-3">
                <div>
                    <h2 class="mb-1 px-3 text-xs font-semibold text-slate-500 dark:text-slate-400">เมนูผู้ใช้ทั่วไป</h2>
                    <flux:sidebar.item icon="house" :href="route('dashboard')" :current="request()->routeIs('dashboard')" wire:navigate>หน้าหลัก</flux:sidebar.item>
                </div>
                @canany(['dashboard.view','steps.submit','profile.manage'])
                    <x-sidebar-section label="สุขภาพของฉัน" icon="heart-pulse" :open="request()->routeIs('dashboard','coach.*','steps.*','health.*','goals.*')">
                        @can('dashboard.view')
                            <flux:sidebar.item icon="sparkles" :href="route('coach.index')" :current="request()->routeIs('coach.*')">ผู้ช่วยการเดิน</flux:sidebar.item>
                        @endcan
                        @can('steps.submit')
                            <flux:sidebar.item icon="arrow-up-tray" :href="route('steps.evidence')" :current="request()->routeIs('steps.evidence*')" wire:navigate>ส่งหลักฐานจำนวนก้าว</flux:sidebar.item>
                        @endcan
                        @can('dashboard.view')
                            <flux:sidebar.item icon="chart-bar" :href="route('health.index')">สถิติสุขภาพของฉัน</flux:sidebar.item>
                        @endcan
                        @can('profile.manage')
                            <flux:sidebar.item icon="flag" :href="route('goals.index')">เป้าหมายของฉัน</flux:sidebar.item>
                        @endcan
                    </x-sidebar-section>
                @endcanany
                @canany(['activities.view','challenges.view','leaderboard.view'])
                    <x-sidebar-section label="กิจกรรมและการแข่งขัน" icon="trophy" :open="request()->routeIs('activities.*','calendar.*','challenges.*','leaderboard')">
                        @can('activities.view')
                            <flux:sidebar.item icon="activity" :href="route('activities.index')">กิจกรรมสุขภาพ</flux:sidebar.item>
                            <flux:sidebar.item icon="calendar-days" :href="route('calendar.index')">ปฏิทินกิจกรรม</flux:sidebar.item>
                        @endcan
                        @can('challenges.view')
                            <flux:sidebar.item icon="flag" :href="route('challenges.index')">ภารกิจและเหรียญ</flux:sidebar.item>
                            <flux:sidebar.item icon="check-badge" :href="route('challenges.index').'#badges'" :current="false">เหรียญความสำเร็จ</flux:sidebar.item>
                        @endcan
                        @can('leaderboard.view')
                            <flux:sidebar.item icon="trophy" :href="route('leaderboard')" wire:navigate>อันดับสุขภาพ</flux:sidebar.item>
                        @endcan
                    </x-sidebar-section>
                @endcanany
                @canany(['points.view','rewards.view'])
                    <x-sidebar-section label="คะแนนและรางวัล" icon="gift" :open="request()->routeIs('points.*','rewards.*')">
                        @can('points.view')
                            <flux:sidebar.item icon="banknotes" :href="route('points.index')">ประวัติคะแนน</flux:sidebar.item>
                        @endcan
                        @can('rewards.view')
                            <flux:sidebar.item icon="gift" :href="route('rewards.index')">แลกรางวัล</flux:sidebar.item>
                            <flux:sidebar.item icon="clock" :href="route('rewards.index').'#reward-history'" :current="false">ประวัติการแลกรางวัล</flux:sidebar.item>
                        @endcan
                    </x-sidebar-section>
                @endcanany
                <x-sidebar-section label="ข้อมูลโครงการ" icon="information-circle" :open="request()->routeIs('announcements.*','rules.*','notices.*','tickets.*')">
                    <flux:sidebar.item icon="newspaper" :href="route('announcements.index')">ข่าวประชาสัมพันธ์</flux:sidebar.item>
                    @can('points.view')
                        <flux:sidebar.item icon="document-text" :href="route('rules.index')">กติกาและเกณฑ์คะแนน</flux:sidebar.item>
                    @endcan
                    <flux:sidebar.item icon="bell" :href="route('notices.index')">การแจ้งเตือน</flux:sidebar.item>
                    <flux:sidebar.item icon="lifebuoy" :href="route('tickets.index')">แจ้งปัญหา</flux:sidebar.item>
                </x-sidebar-section>

                @if ($adminSections || auth()->user()->canAny(['users.manage', 'departments.manage', 'evidences.review', 'fraud.review', 'points.manage', 'reports.view', 'settings.manage']))
                    <x-sidebar-section admin :open="$inAdmin && ! $inSettings">
                        @foreach ([
                            ['reports.view','admin.overview','chart-pie','ภาพรวมผู้ดูแลระบบ'],
                            ['users.manage','admin.participants.index','users','จัดการผู้เข้าร่วม'],
                            ['departments.manage','admin.departments','building-office','จัดการหน่วยงาน'],
                            ['evidences.review','admin.evidences','document-check','ตรวจหลักฐานจำนวนก้าว'],
                            ['fraud.review','admin.risks','shield-exclamation','ตรวจสอบความผิดปกติ'],
                        ] as [$permission,$name,$icon,$label])
                            @can($permission)
                                <flux:sidebar.item :icon="$icon" :href="route($name)" :current="request()->routeIs($name)">{{ $label }}</flux:sidebar.item>
                            @endcan
                        @endforeach
                        @foreach ($adminSections as $section => [$icon, $label])
                            <flux:sidebar.item :icon="$icon" :href="route('project.admin', $section)" :current="request()->route('section') === $section">{{ $label }}</flux:sidebar.item>
                        @endforeach
                        @foreach ([
                            ['points.manage','admin.points','banknotes','จัดการคะแนน'],
                            ['settings.manage','admin.announcements','newspaper','จัดการประกาศ'],
                            ['settings.manage','admin.broadcast','megaphone','ส่งการแจ้งเตือน'],
                            ['users.manage','admin.tickets','chat-bubble-left-right','จัดการคำร้อง'],
                            ['reports.view','admin.reports','document-chart-bar','รายงานและสถิติ'],
                        ] as [$permission,$name,$icon,$label])
                            @can($permission)
                                <flux:sidebar.item :icon="$icon" :href="route($name)" :current="request()->routeIs($name)">{{ $label }}</flux:sidebar.item>
                            @endcan
                        @endforeach
                    </x-sidebar-section>
                @endif
                @can('settings.manage')
                    <x-sidebar-section admin label="ตั้งค่าระบบ" icon="cog" :open="$inSettings">
                        <flux:sidebar.item icon="adjustments-horizontal" :href="route('admin.settings')">ตั้งค่าทั่วไป</flux:sidebar.item>
                        <flux:sidebar.item icon="banknotes" :href="route('admin.rules')">ตั้งค่าเกณฑ์คะแนน</flux:sidebar.item>
                        <flux:sidebar.item icon="calendar" :href="route('admin.period')">จัดการรอบโครงการ</flux:sidebar.item>
                        @role('super-admin')
                            <flux:sidebar.item icon="key" :href="route('admin.roles')">สิทธิ์และบทบาทผู้ใช้</flux:sidebar.item>
                            <flux:sidebar.item icon="clipboard-document-list" :href="route('admin.audit')">ประวัติการดำเนินการ</flux:sidebar.item>
                            <flux:sidebar.item icon="lock-closed" :href="route('admin.privacy')">คำขอข้อมูลส่วนบุคคล</flux:sidebar.item>
                            <flux:sidebar.item icon="server" :href="route('admin.status')">สถานะระบบ</flux:sidebar.item>
                            <flux:sidebar.item icon="finger-print" :href="route('admin.authentik')">การเชื่อมต่อ Authentik</flux:sidebar.item>
                            <flux:sidebar.item icon="sparkles" :href="route('admin.ai.index')">การใช้งาน AI</flux:sidebar.item>
                        @endrole
                    </x-sidebar-section>
                @endcan

                <flux:sidebar.group class="border-t border-slate-200 pt-3 dark:border-slate-700">
                    <h2 class="mb-1 px-3 text-xs font-semibold text-slate-500 dark:text-slate-400">บัญชีของฉัน</h2>
                    <flux:sidebar.item icon="user-round" :href="route('profile.edit')" :current="request()->routeIs('profile.*')" wire:navigate>
                        โปรไฟล์
                    </flux:sidebar.item>
                    @can('profile.manage')
                        <flux:sidebar.item icon="lock-closed" :href="route('privacy.index')">ความเป็นส่วนตัว</flux:sidebar.item>
                    @endcan
                    @can('dashboard.view')
                        <flux:sidebar.item icon="smartphone" href="/offline.html">โหมดออฟไลน์</flux:sidebar.item>
                    @endcan
                    <form method="post" action="{{ route('logout') }}">
                        @csrf
                        <flux:sidebar.item as="button" type="submit" icon="arrow-right-start-on-rectangle">ออกจากระบบ</flux:sidebar.item>
                    </form>
                </flux:sidebar.group>
            </flux:sidebar.nav>

            <flux:spacer />

            <div class="mx-3 mb-3 rounded-2xl border border-brand-100 bg-brand-50 p-3 text-sm text-brand-900 dark:border-brand-900 dark:bg-teal-950/50 dark:text-brand-100">
                <div class="flex items-center gap-2 font-semibold"><flux:icon.heart-pulse class="size-4" /> {{ $projectInfo['name'] }}</div>
                <p class="mt-1 text-xs leading-5 text-brand-700 dark:text-brand-300">โครงการส่งเสริมสุขภาวะ คณะวิทยาการจัดการ ม.อ. ปี {{ $projectInfo['year'] }}</p>
            </div>

            <x-desktop-user-menu class="hidden lg:block" :name="auth()->user()->name" />
        </flux:sidebar>

        <flux:header class="sticky top-0 z-10 border-b border-white/60 bg-[#f3f7f6]/80 px-4 backdrop-blur-xl lg:hidden dark:border-white/5 dark:bg-slate-950/80">
            <div class="flex min-w-0 items-center gap-1">
                <flux:sidebar.toggle class="lg:hidden" icon="bars-2" inset="left" />
                <a href="{{ route('dashboard') }}" wire:navigate class="flex min-w-0 items-center gap-2 rounded-xl px-1.5 py-1">
                    <span class="flex size-8 shrink-0 items-center justify-center rounded-[.65rem] bg-brand-600 text-white">
                        <x-app-logo-icon class="size-4.5" />
                    </span>
                    <span class="truncate text-sm font-bold tracking-tight text-slate-950 dark:text-white">WellPoint</span>
                </a>
            </div>

            <flux:spacer />

            <flux:dropdown position="top" align="end">
                <flux:profile
                    :initials="auth()->user()->initials()"
                    circle
                    class="[&_[data-flux-avatar]]:bg-brand-100! [&_[data-flux-avatar]]:text-brand-800!"
                    icon-trailing="chevron-down"
                />

                <flux:menu>
                    <flux:menu.radio.group>
                        <div class="p-0 text-sm font-normal">
                            <div class="flex items-center gap-2 px-1 py-1.5 text-start text-sm">
                                <flux:avatar
                                    :name="auth()->user()->name"
                                    :initials="auth()->user()->initials()"
                    class="[&_[data-flux-avatar]]:rounded-full! [&_[data-flux-avatar]]:bg-brand-100! [&_[data-flux-avatar]]:text-brand-800!"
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

        <nav aria-label="เมนูหลักบนมือถือ" class="health-tabs lg:hidden">
            @foreach ([
                ['dashboard', 'house', 'หน้าหลัก', null, ['dashboard', 'coach.*']],
                ['steps.evidence', 'arrow-up-tray', 'ส่งหลักฐาน', 'steps.submit', ['steps.evidence*']],
                ['activities.index', 'activity', 'กิจกรรม', 'activities.view', ['activities.*', 'challenges.*', 'rewards.*']],
                ['leaderboard', 'trophy', 'อันดับ', 'leaderboard.view', ['leaderboard']],
                ['profile.edit', 'user-round', 'โปรไฟล์', null, ['profile.*']],
            ] as [$route, $icon, $label, $permission, $patterns])
                @if (! $permission || auth()->user()->can($permission))
                    <a href="{{ route($route) }}" @if ($route !== 'activities.index') wire:navigate @endif
                        @if (request()->routeIs(...$patterns)) aria-current="page" @endif>
                        <flux:icon :name="$icon" class="size-[1.4rem]" />
                        {{ $label }}
                    </a>
                @else
                    <span aria-disabled="true" class="opacity-40"><flux:icon :name="$icon" class="size-[1.4rem]" />{{ $label }}</span>
                @endif
            @endforeach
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
