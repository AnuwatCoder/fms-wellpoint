<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="scroll-pt-16 motion-safe:scroll-smooth">
    <head>
        @include('partials.head', ['title' => 'Smart Health Bank'])
        <meta name="description" content="FMS WellPoint ระบบ Smart Health Bank สำหรับบุคลากรคณะวิทยาการจัดการ มหาวิทยาลัยสงขลานครินทร์ บันทึกก้าวเดินและสะสม WellPoint">
    </head>
    <body class="health-background min-h-screen pb-[calc(4.5rem+env(safe-area-inset-bottom))] lg:pb-0">
        <x-loading-screen />

        <header class="sticky top-0 z-50 border-b border-white/60 bg-[#f3f7f6]/80 backdrop-blur-xl dark:border-white/5 dark:bg-slate-950/80">
            <div class="mx-auto flex h-16 max-w-6xl items-center justify-between gap-2 px-4 sm:px-8">
                <x-app-logo href="{{ route('home') }}" class="min-h-11 min-w-0 me-0 [&>div:last-child]:text-base [&>div:last-child]:font-bold" />

                <nav
                    aria-label="เมนูหลัก"
                    class="health-tabs lg:static lg:gap-8 lg:border-0 lg:bg-transparent lg:p-0 lg:backdrop-blur-none lg:dark:bg-transparent"
                    x-data="{
                        current: 'concept',
                        update() {
                            const threshold = window.innerHeight * 0.35
                            const stepsTop = document.getElementById('how-it-works').getBoundingClientRect().top
                            const atBottom = window.scrollY + window.innerHeight >= document.documentElement.scrollHeight - 2
                            if (atBottom && stepsTop > 0 && location.hash === '#how-it-works') {
                                this.current = 'how-it-works'
                            } else if (window.scrollY < 2 && location.hash !== '#privacy') {
                                this.current = 'concept'
                            } else if (atBottom || document.getElementById('privacy').getBoundingClientRect().top < threshold) {
                                this.current = 'privacy'
                            } else {
                                this.current = stepsTop < threshold ? 'how-it-works' : 'concept'
                            }
                        }
                    }"
                    x-init="update()"
                    @scroll.window.debounce.80ms="update()"
                    @hashchange.window="update()"
                    @resize.window.debounce="update()"
                >
                    @foreach ([
                        ['concept', 'house', 'หน้าแรก'],
                        ['how-it-works', 'footprints', 'วิธีสะสมแต้ม'],
                        ['privacy', 'shield-check', 'ความเป็นส่วนตัว'],
                    ] as [$section, $icon, $label])
                        <a
                            href="#{{ $section }}"
                            @click="current = '{{ $section }}'"
                            :aria-current="current === '{{ $section }}' ? 'location' : null"
                            class="lg:min-h-11 lg:flex-auto lg:text-sm"
                        >
                            <flux:icon :name="$icon" class="size-5.5 lg:hidden" />
                            {{ $label }}
                        </a>
                    @endforeach
                </nav>

                <div class="flex shrink-0 items-center gap-2">
                    <x-appearance-menu />
                    @auth
                        <a href="{{ route('dashboard') }}" wire:navigate class="inline-flex min-h-11 items-center gap-2 text-sm font-semibold text-brand-700 dark:text-brand-300">
                            <flux:icon.layout-grid class="size-4.5" /> หน้าหลัก
                        </a>
                    @else
                        <a href="{{ route('login') }}" wire:navigate class="inline-flex min-h-11 items-center gap-1.5 rounded-full bg-white px-3 text-sm font-semibold text-brand-700 transition hover:bg-brand-50 sm:px-4 dark:bg-slate-900 dark:text-brand-300 dark:hover:bg-brand-900">
                            <flux:icon.user-round class="size-4.5" /> เข้าสู่ระบบ
                        </a>
                    @endauth
                </div>
            </div>
        </header>

        <main class="mx-auto grid max-w-6xl gap-8 px-4 pt-4 sm:gap-12 sm:px-8 sm:pt-8 lg:pt-12">
            <section id="concept" class="mx-auto grid w-full max-w-xl items-center gap-5 lg:max-w-none lg:grid-cols-[1fr_1.05fr] lg:gap-x-12 lg:gap-y-7 lg:pb-5">
                <div class="lg:self-end">
                    <p class="mb-2 text-sm font-semibold text-brand-700 lg:mb-4 lg:text-base dark:text-brand-300">โครงการส่งเสริมสุขภาวะ 2570</p>
                    <h1 class="text-[clamp(1.75rem,9vw,2.75rem)] leading-[1.19] font-bold tracking-tight lg:text-[clamp(2.65rem,4.2vw,3.5rem)]">
                        ทุกก้าวมีความหมาย
                        <span class="block text-brand-700 dark:text-brand-300">เดินสะสม WellPoint</span>
                    </h1>
                    <p class="mt-3 text-[.938rem] leading-relaxed text-slate-600 lg:mt-5 lg:text-lg dark:text-slate-300">
                        สำหรับบุคลากรคณะวิทยาการจัดการ<br>มหาวิทยาลัยสงขลานครินทร์
                    </p>
                </div>

                @php($sampleWeek = [10100, 6100, 11200, 10400, 5300, 11800, 8240])
                <div class="health-card grid gap-4 lg:col-start-2 lg:row-span-2 lg:row-start-1 lg:gap-6 lg:p-7">
                    <div class="flex items-center justify-between">
                        <h2 class="health-heading text-brand-700 dark:text-brand-300"><flux:icon.heart-pulse class="size-5" />สรุปสุขภาพ</h2>
                        <span class="rounded-full bg-slate-100 px-2.5 py-1 text-xs font-medium text-slate-600 dark:bg-slate-800 dark:text-slate-300">ข้อมูลตัวอย่าง</span>
                    </div>
                    <x-activity-rings :steps="8240" :goal="10000" :goal-days="4" :recorded-days="23" />
                    <div class="flex items-center justify-between gap-4 border-t border-slate-100 pt-4 dark:border-slate-800">
                        <div>
                            <p class="flex items-center gap-1.5 text-sm font-semibold text-brand-700 dark:text-brand-300"><flux:icon.footprints class="size-4" />เฉลี่ย 7 วัน</p>
                            <p class="mt-1 text-sm text-slate-500 dark:text-slate-400"><strong class="mr-1 text-2xl leading-none font-bold tracking-tight text-slate-950 tabular-nums sm:text-3xl dark:text-white">{{ number_format(array_sum($sampleWeek)/7) }}</strong>ก้าว</p>
                        </div>
                        <div aria-hidden="true" class="flex h-14 w-[45%] items-end justify-end gap-[5%]">
                            @foreach ($sampleWeek as $value)
                                <div class="w-[10%] rounded-md {{ $loop->last ? 'bg-brand-700 dark:bg-brand-300' : 'bg-brand-400 dark:bg-brand-600' }}" style="height:{{ round($value/120) }}%"></div>
                            @endforeach
                        </div>
                    </div>
                </div>

                <div class="lg:self-start">
                    @php($action = auth()->check() ? 'dashboard' : (Route::has('register') ? 'register' : 'login'))
                    <a href="{{ route($action) }}" wire:navigate class="project-button min-h-13 w-full px-8 text-base lg:w-fit">
                        {{ match ($action) {
                            'dashboard' => 'ไปยังหน้าหลัก',
                            'register' => 'สมัครเข้าร่วมโครงการ',
                            'login' => 'เริ่มต้นใช้งาน',
                        } }}
                        <flux:icon.arrow-right class="size-5" />
                    </a>
                </div>
            </section>

            <section id="how-it-works" class="mx-auto w-full max-w-xl lg:max-w-none">
                <h2 class="mb-3 text-2xl font-bold tracking-tight">สะสมแต้มใน 3 ขั้นตอน</h2>
                <div class="health-card grid overflow-hidden p-0! lg:grid-cols-[1fr_1.05fr] lg:items-center">
                    <ol class="divide-y divide-slate-100 px-5 sm:px-7 dark:divide-slate-800">
                        @foreach ([
                            ['arrow-up-tray', 'ส่งหลักฐานจำนวนก้าว', 'อัปโหลดภาพจากแอปสุขภาพที่เห็นวันที่และจำนวนก้าวชัดเจน', 'bg-brand-600'],
                            ['shield-check', 'ตรวจสอบจำนวนก้าว', 'ผู้ดูแลตรวจภาพและจำนวนก้าวตามเกณฑ์ของโครงการ', 'bg-sky-500'],
                            ['gift', 'รับ WellPoint', 'ดูคะแนนสะสม ติดตามเป้าหมาย และแลกรางวัล', 'bg-amber-500'],
                        ] as [$icon, $label, $body, $color])
                            <li class="flex items-start gap-3 py-5 sm:gap-4">
                                <div class="grid size-10 shrink-0 place-items-center rounded-xl text-white {{ $color }}"><flux:icon :name="$icon" class="size-6" /></div>
                                <div>
                                    <h3 class="font-bold">{{ $loop->iteration }}. {{ $label }}</h3>
                                    <p class="mt-1 text-sm leading-6 text-slate-600 dark:text-slate-300">{{ $body }}</p>
                                </div>
                            </li>
                        @endforeach
                    </ol>
                    <img src="{{ asset('images/wellpoint-walk.svg') }}" alt="" width="480" height="290" class="w-full self-end bg-linear-to-b from-transparent to-brand-100 dark:to-brand-950">
                </div>
            </section>

            <section id="privacy" class="mx-auto w-full max-w-xl lg:max-w-none">
                <h2 class="mb-3 text-2xl font-bold tracking-tight">ข้อมูลสุขภาพเป็นของคุณ</h2>
                <div class="health-card grid gap-5 sm:grid-cols-2 lg:gap-x-12 lg:gap-y-7">
                    <div>
                        <h3 class="health-heading text-brand-700 dark:text-brand-300"><flux:icon.user-round class="size-5" />การแสดงชื่อ</h3>
                        <p class="mt-1.5 text-sm leading-6 text-slate-600 dark:text-slate-300">คุณเลือกได้ว่าจะเข้าร่วมตารางอันดับหรือไม่ และกำหนดชื่อที่แสดงได้ในโปรไฟล์</p>
                    </div>
                    <div>
                        <h3 class="health-heading text-brand-700 dark:text-brand-300"><flux:icon.shield-check class="size-5" />หลักฐานเป็นส่วนตัว</h3>
                        <p class="mt-1.5 text-sm leading-6 text-slate-600 dark:text-slate-300">ภาพใช้ตรวจสอบจำนวนก้าวหรือกิจกรรมโดยผู้มีสิทธิ์เท่านั้น และจะไม่แสดงบนตารางอันดับ</p>
                    </div>
                    <div>
                        <h3 class="health-heading text-brand-700 dark:text-brand-300"><flux:icon.adjustments-horizontal class="size-5" />คุณควบคุมข้อมูลได้</h3>
                        <p class="mt-1.5 text-sm leading-6 text-slate-600 dark:text-slate-300">ถอนความยินยอมด้านอันดับ ปรับการแจ้งเตือน และส่งคำขอลบบัญชีได้จากระบบ</p>
                    </div>
                    <div>
                        <h3 class="health-heading text-brand-700 dark:text-brand-300"><flux:icon.lock-closed class="size-5" />ใช้เท่าที่จำเป็น</h3>
                        <p class="mt-1.5 text-sm leading-6 text-slate-600 dark:text-slate-300">ระบบใช้ข้อมูลเพื่อดำเนินโครงการ ตรวจหลักฐาน คำนวณคะแนน มอบรางวัล และรักษาความปลอดภัย</p>
                    </div>
                    <div class="flex flex-col items-start justify-between gap-4 border-t border-slate-200 pt-5 sm:col-span-2 sm:flex-row sm:items-center dark:border-slate-700">
                        <p class="max-w-2xl text-sm leading-6 text-slate-600 dark:text-slate-300">อ่านรายละเอียดข้อมูลที่เก็บ วัตถุประสงค์ ผู้รับข้อมูล ระยะเวลาเก็บ สิทธิ และช่องทางติดต่อ DPO ก่อนเข้าร่วมโครงการ</p>
                        <a href="{{ route('privacy.notice') }}" class="project-button shrink-0">
                            <flux:icon.document-text class="size-4.5" />
                            อ่านประกาศฉบับเต็ม
                        </a>
                    </div>
                </div>
            </section>
        </main>

        <footer class="px-4 py-7 text-center text-sm text-slate-500 dark:text-slate-400">
            FMS WellPoint · Smart Health Bank · <a href="{{ route('privacy.notice') }}" class="font-semibold text-brand-700 hover:underline dark:text-brand-300">ประกาศความเป็นส่วนตัว</a>
        </footer>

        <x-pwa-status />
        @fluxScripts
    </body>
</html>
