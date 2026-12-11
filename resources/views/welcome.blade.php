<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('partials.head', ['title' => 'Smart Health Bank'])
        <meta name="description" content="FMS WellPoint ระบบ Smart Health Bank ที่เปลี่ยนการดูแลสุขภาพในทุกวันให้เป็น WellPoint สำหรับบุคลากรคณะวิทยาการจัดการ มหาวิทยาลัยสงขลานครินทร์">
    </head>
    <body class="min-h-screen bg-[radial-gradient(circle_at_top,_#ecfdf5_0,_#f8fafc_36rem)] text-slate-900 antialiased selection:bg-brand-200 selection:text-brand-950 dark:bg-[radial-gradient(circle_at_top,_#134e4a_0,_#020617_34rem)] dark:text-slate-100 dark:selection:bg-brand-800 dark:selection:text-white">
        <header class="sticky top-0 z-50 border-b border-white/70 bg-white/75 shadow-[0_8px_30px_-24px_rgba(15,23,42,0.65)] backdrop-blur-xl dark:border-slate-800/80 dark:bg-slate-950/75">
            <div class="mx-auto flex min-h-16 max-w-7xl items-center justify-between gap-3 px-4 sm:min-h-18 sm:px-8">
                <x-app-logo href="{{ route('home') }}" />

                <nav aria-label="เมนูหลัก" class="hidden items-center gap-8 text-sm font-medium text-slate-600 md:flex dark:text-slate-300">
                    <a href="#concept" class="transition hover:text-brand-700 dark:hover:text-brand-300">แนวคิด</a>
                    <a href="#how-it-works" class="transition hover:text-brand-700 dark:hover:text-brand-300">วิธีทำงาน</a>
                    <a href="#privacy" class="transition hover:text-brand-700 dark:hover:text-brand-300">ความเป็นส่วนตัว</a>
                </nav>

                <div class="flex items-center gap-2">
                    @auth
                        <flux:button :href="route('dashboard')" wire:navigate variant="primary" icon="house">
                            <span class="hidden sm:inline">เข้าสู่หน้าหลัก</span>
                            <span class="sm:hidden">หน้าหลัก</span>
                        </flux:button>
                    @else
                        <flux:button :href="route('login')" wire:navigate variant="ghost">เข้าสู่ระบบ</flux:button>

                        @if (Route::has('register'))
                            <span class="hidden sm:inline-flex">
                                <flux:button :href="route('register')" wire:navigate variant="primary">สมัครเข้าร่วม</flux:button>
                            </span>
                        @endif
                    @endauth
                </div>
            </div>
        </header>

        <main>
            <section id="concept" class="relative isolate scroll-mt-18 overflow-hidden">
                <div aria-hidden="true" class="absolute -left-32 top-20 -z-10 size-80 rounded-full bg-brand-200/50 blur-3xl dark:bg-brand-900/30"></div>
                <div aria-hidden="true" class="absolute -right-24 top-0 -z-10 size-96 rounded-full bg-amber-100/70 blur-3xl dark:bg-amber-900/20"></div>

                <div class="mx-auto grid max-w-7xl items-center gap-12 px-4 py-11 sm:px-8 sm:py-20 lg:grid-cols-[1.02fr_0.98fr] lg:gap-20 lg:py-24">
                    <div class="max-w-3xl">
                        <div class="inline-flex items-center gap-2 rounded-full border border-brand-200 bg-white/80 px-3 py-1.5 text-sm font-semibold text-brand-800 shadow-sm backdrop-blur dark:border-brand-800 dark:bg-slate-900/80 dark:text-brand-200">
                            <span class="relative flex size-2">
                                <span class="absolute inline-flex size-full animate-ping rounded-full bg-brand-400 opacity-60 motion-reduce:animate-none"></span>
                                <span class="relative inline-flex size-2 rounded-full bg-brand-500"></span>
                            </span>
                            โครงการส่งเสริมสุขภาวะ พ.ศ. 2570
                        </div>

                        <h1 class="mt-6 text-[2.55rem] font-bold leading-[1.12] tracking-tight text-slate-950 sm:mt-7 sm:text-5xl lg:text-[4rem] dark:text-white">
                            ทุกก้าวมีความหมาย
                            <span class="block text-brand-700 dark:text-brand-300">เปลี่ยนสุขภาพดีเป็น WellPoint</span>
                        </h1>

                        <p class="mt-5 max-w-2xl text-base leading-7 text-slate-600 sm:mt-6 sm:text-lg sm:leading-8 dark:text-slate-300">
                            Smart Health Bank สำหรับบุคลากรคณะวิทยาการจัดการ มหาวิทยาลัยสงขลานครินทร์ ช่วยให้การเดินและกิจกรรมสุขภาพในแต่ละวันกลายเป็นแรงจูงใจที่มองเห็นได้
                        </p>

                        <div class="mt-8 flex flex-col gap-3 sm:flex-row">
                            @auth
                                <flux:button :href="route('dashboard')" wire:navigate variant="primary" icon="house" class="h-12 justify-center px-6 sm:justify-center">ไปยังหน้าหลัก</flux:button>
                            @else
                                <flux:button :href="route('login')" wire:navigate variant="primary" class="h-12 justify-center px-6 sm:justify-center">เริ่มต้นใช้งาน</flux:button>

                                @if (Route::has('register'))
                                    <flux:button :href="route('register')" wire:navigate variant="outline" class="h-12 justify-center px-6 sm:justify-center">สร้างบัญชี</flux:button>
                                @endif
                            @endauth
                        </div>

                        <div class="mt-8 flex flex-wrap gap-x-6 gap-y-3 text-sm text-slate-600 dark:text-slate-400">
                            <span class="inline-flex items-center gap-2"><flux:icon.shield-check class="size-4 text-brand-600 dark:text-brand-400" />คุ้มครองข้อมูลส่วนบุคคล</span>
                            <span class="inline-flex items-center gap-2"><flux:icon.smartphone class="size-4 text-brand-600 dark:text-brand-400" />ออกแบบเพื่อมือถือ</span>
                            <span class="inline-flex items-center gap-2"><flux:icon.heart-pulse class="size-4 text-brand-600 dark:text-brand-400" />ส่งเสริมสุขภาพอย่างต่อเนื่อง</span>
                        </div>
                    </div>

                    <div class="relative mx-auto w-full max-w-xl lg:mx-0">
                        <div aria-hidden="true" class="absolute -inset-6 -z-10 rounded-[3rem] bg-linear-to-br from-brand-200/70 via-white/30 to-amber-200/60 blur-2xl dark:from-brand-900/50 dark:via-transparent dark:to-amber-900/30"></div>

                        <div class="overflow-hidden rounded-[2rem] border border-white/80 bg-white/85 p-3 shadow-[0_32px_80px_-32px_rgba(15,118,110,0.4)] backdrop-blur-xl dark:border-slate-700 dark:bg-slate-900/90">
                            <div class="relative overflow-hidden rounded-[1.5rem] bg-linear-to-br from-brand-700 via-brand-700 to-brand-900 p-6 text-white sm:p-8">
                                <div aria-hidden="true" class="absolute -right-12 -top-20 size-64 rounded-full border-[36px] border-white/5"></div>
                                <div aria-hidden="true" class="absolute -bottom-24 -left-20 size-56 rounded-full bg-white/5"></div>

                                <div class="relative flex items-start justify-between gap-4">
                                    <div>
                                        <p class="text-sm font-medium text-brand-100">FMS Smart Health Bank</p>
                                        <h2 class="mt-2 text-2xl font-bold sm:text-3xl">พื้นที่สุขภาพของคุณ</h2>
                                    </div>
                                    <div class="flex size-12 shrink-0 items-center justify-center rounded-2xl bg-white/15 ring-1 ring-white/20">
                                        <flux:icon.heart-pulse class="size-7" />
                                    </div>
                                </div>

                                <div class="relative mt-9 rounded-2xl border border-white/15 bg-white/10 p-5 backdrop-blur">
                                    <div class="flex items-center justify-between gap-3">
                                        <div>
                                            <p class="text-sm text-brand-100">WellPoint ของฉัน</p>
                                            <p class="mt-1 text-xl font-semibold">เริ่มส่งหลักฐานและสะสมแต้ม</p>
                                        </div>
                                        <span class="rounded-full bg-amber-300 px-3 py-1 text-xs font-bold text-amber-950">Phase 3 พร้อมใช้</span>
                                    </div>
                                    <div class="mt-5 h-2 overflow-hidden rounded-full bg-black/15">
                                        <div class="h-full w-1/3 rounded-full bg-linear-to-r from-amber-300 to-amber-200"></div>
                                    </div>
                                </div>
                            </div>

                            <div class="grid gap-3 p-3 sm:grid-cols-3">
                                <div class="rounded-2xl bg-brand-50 p-4 dark:bg-brand-950/60">
                                    <div class="flex size-9 items-center justify-center rounded-xl bg-white text-brand-700 shadow-sm dark:bg-slate-800 dark:text-brand-300"><flux:icon.footprints class="size-5" /></div>
                                    <p class="mt-4 font-semibold">บันทึกการเดิน</p>
                                    <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">หลักฐานที่ตรวจสอบได้</p>
                                </div>
                                <div class="rounded-2xl bg-amber-50 p-4 dark:bg-amber-950/40">
                                    <div class="flex size-9 items-center justify-center rounded-xl bg-white text-amber-700 shadow-sm dark:bg-slate-800 dark:text-amber-300"><flux:icon.activity class="size-5" /></div>
                                    <p class="mt-4 font-semibold">ทำกิจกรรม</p>
                                    <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">สร้างนิสัยสุขภาพดี</p>
                                </div>
                                <div class="rounded-2xl bg-sky-50 p-4 dark:bg-sky-950/40">
                                    <div class="flex size-9 items-center justify-center rounded-xl bg-white text-sky-700 shadow-sm dark:bg-slate-800 dark:text-sky-300"><flux:icon.trophy class="size-5" /></div>
                                    <p class="mt-4 font-semibold">รับ WellPoint</p>
                                    <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">เติบโตไปด้วยกัน</p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            <section id="how-it-works" class="scroll-mt-18 border-y border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
                <div class="mx-auto max-w-7xl px-5 py-16 sm:px-8 sm:py-20">
                    <div class="mx-auto max-w-2xl text-center">
                        <p class="text-sm font-bold uppercase tracking-[0.18em] text-brand-700 dark:text-brand-300">How it works</p>
                        <h2 class="mt-3 text-3xl font-bold tracking-tight text-slate-950 sm:text-4xl dark:text-white">สุขภาพดี เริ่มจากเรื่องง่ายในทุกวัน</h2>
                        <p class="mt-4 leading-7 text-slate-600 dark:text-slate-400">ออกแบบกระบวนการให้เข้าใจง่าย โปร่งใส และให้สมาชิกควบคุมข้อมูลของตนเอง</p>
                    </div>

                    <ol class="-mx-5 mt-10 flex snap-x snap-mandatory gap-4 overflow-x-auto px-5 pb-4 [scrollbar-width:none] sm:-mx-8 sm:px-8 lg:mx-0 lg:mt-12 lg:grid lg:grid-cols-3 lg:gap-5 lg:overflow-visible lg:px-0 lg:pb-0 [&::-webkit-scrollbar]:hidden">
                        <li class="relative min-w-[84vw] max-w-sm snap-center rounded-[2rem] bg-[#f9fbfa] p-6 shadow-sm ring-1 ring-slate-200 sm:min-w-[22rem] lg:min-w-0 lg:max-w-none dark:bg-slate-950/60 dark:ring-slate-700">
                            <div class="flex items-center justify-between gap-4">
                                <span class="flex size-11 items-center justify-center rounded-2xl bg-brand-600 text-lg font-bold text-white shadow-lg shadow-brand-900/15">1</span>
                                <span class="rounded-full border border-brand-200 bg-brand-50 px-3 py-1 text-xs font-semibold text-brand-800 dark:border-brand-800 dark:bg-brand-950 dark:text-brand-200">Phase 3</span>
                            </div>
                            <flux:icon.footprints class="mt-8 size-8 text-brand-600 dark:text-brand-400" />
                            <h3 class="mt-4 text-xl font-bold">บันทึกก้าวและกิจกรรม</h3>
                            <p class="mt-3 leading-7 text-slate-600 dark:text-slate-400">ส่งหลักฐานกิจกรรมสุขภาพจากอุปกรณ์ที่คุณใช้อยู่ โดยข้อมูลหลักฐานจะเป็นแบบส่วนตัว</p>
                        </li>

                        <li class="relative min-w-[84vw] max-w-sm snap-center rounded-[2rem] bg-[#f9fbfa] p-6 shadow-sm ring-1 ring-slate-200 sm:min-w-[22rem] lg:min-w-0 lg:max-w-none dark:bg-slate-950/60 dark:ring-slate-700">
                            <div class="flex items-center justify-between gap-4">
                                <span class="flex size-11 items-center justify-center rounded-2xl bg-amber-400 text-lg font-bold text-amber-950 shadow-lg shadow-amber-900/10">2</span>
                                <span class="rounded-full border border-brand-200 bg-brand-50 px-3 py-1 text-xs font-semibold text-brand-800 dark:border-brand-800 dark:bg-brand-950 dark:text-brand-200">Phase 2</span>
                            </div>
                            <flux:icon.shield-check class="mt-8 size-8 text-amber-600 dark:text-amber-300" />
                            <h3 class="mt-4 text-xl font-bold">ตรวจสอบอย่างโปร่งใส</h3>
                            <p class="mt-3 leading-7 text-slate-600 dark:text-slate-400">ระบบและผู้ดูแลตรวจสอบความถูกต้องตามกติกาเดียวกัน พร้อมเก็บประวัติที่ตรวจสอบย้อนหลังได้</p>
                        </li>

                        <li class="relative min-w-[84vw] max-w-sm snap-center rounded-[2rem] bg-[#f9fbfa] p-6 shadow-sm ring-1 ring-slate-200 sm:min-w-[22rem] lg:min-w-0 lg:max-w-none dark:bg-slate-950/60 dark:ring-slate-700">
                            <div class="flex items-center justify-between gap-4">
                                <span class="flex size-11 items-center justify-center rounded-2xl bg-sky-500 text-lg font-bold text-white shadow-lg shadow-sky-900/10">3</span>
                                <span class="rounded-full border border-brand-200 bg-brand-50 px-3 py-1 text-xs font-semibold text-brand-800 dark:border-brand-800 dark:bg-brand-950 dark:text-brand-200">Phase 2</span>
                            </div>
                            <flux:icon.trophy class="mt-8 size-8 text-sky-600 dark:text-sky-300" />
                            <h3 class="mt-4 text-xl font-bold">สะสม WellPoint</h3>
                            <p class="mt-3 leading-7 text-slate-600 dark:text-slate-400">รับคะแนนตามเกณฑ์ที่ประกาศไว้ ใช้ติดตามความก้าวหน้าและร่วมสร้างวัฒนธรรมองค์กรสุขภาวะ</p>
                        </li>
                    </ol>
                </div>
            </section>

            <section id="privacy" class="relative scroll-mt-18 overflow-hidden bg-brand-950 text-white">
                <div aria-hidden="true" class="absolute inset-y-0 right-0 w-1/2 bg-[radial-gradient(circle_at_center,rgba(45,212,191,0.18),transparent_65%)]"></div>
                <div class="relative mx-auto grid max-w-7xl items-center gap-12 px-5 py-16 sm:px-8 sm:py-20 lg:grid-cols-[0.85fr_1.15fr]">
                    <div>
                        <div class="flex size-14 items-center justify-center rounded-2xl bg-white/10 ring-1 ring-white/15">
                            <flux:icon.shield-check class="size-8 text-brand-300" />
                        </div>
                        <p class="mt-6 text-sm font-bold uppercase tracking-[0.18em] text-brand-300">Privacy by design</p>
                        <h2 class="mt-3 text-3xl font-bold tracking-tight sm:text-4xl">ข้อมูลสุขภาพเป็นของคุณ</h2>
                        <p class="mt-5 max-w-xl leading-8 text-brand-50/75">ระบบถูกวางโครงสร้างให้เก็บข้อมูลเท่าที่จำเป็น แยกสิทธิ์ตามบทบาท และไม่เปิดเผยหลักฐานสุขภาพของสมาชิกบนอันดับสาธารณะ</p>
                    </div>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <div class="rounded-3xl border border-white/10 bg-white/7 p-5 backdrop-blur">
                            <flux:icon.user-round class="size-6 text-brand-300" />
                            <h3 class="mt-4 font-bold">ควบคุมชื่อที่แสดง</h3>
                            <p class="mt-2 text-sm leading-6 text-brand-50/65">เลือกเข้าร่วมอันดับและกำหนดการแสดงชื่อได้จากโปรไฟล์</p>
                        </div>
                        <div class="rounded-3xl border border-white/10 bg-white/7 p-5 backdrop-blur">
                            <flux:icon.database class="size-6 text-brand-300" />
                            <h3 class="mt-4 font-bold">หลักฐานเป็นส่วนตัว</h3>
                            <p class="mt-2 text-sm leading-6 text-brand-50/65">ไฟล์สุขภาพใช้เพื่อการตรวจสอบตามวัตถุประสงค์ของโครงการเท่านั้น</p>
                        </div>
                        <div class="rounded-3xl border border-white/10 bg-white/7 p-5 backdrop-blur sm:col-span-2">
                            <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                                <div>
                                    <p class="font-bold">Minimum Viable Product พร้อมใช้งานแล้ว</p>
                                    <p class="mt-1 text-sm text-brand-50/65">ติดตั้งเป็น PWA นับก้าวสดแบบออฟไลน์ ส่งหลักฐาน ตรวจสอบ WellPoint และดูอันดับได้ในกระบวนการเดียว</p>
                                </div>
                                <span class="w-fit shrink-0 rounded-full bg-brand-300 px-3 py-1.5 text-xs font-bold text-brand-950">Phase 3 implemented</span>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            <section class="bg-[#f7faf9] dark:bg-slate-950">
                <div class="mx-auto max-w-5xl px-5 py-16 text-center sm:px-8 sm:py-20">
                    <div class="mx-auto flex size-14 items-center justify-center rounded-2xl bg-brand-100 text-brand-700 dark:bg-brand-950 dark:text-brand-300">
                        <flux:icon.heart-pulse class="size-8" />
                    </div>
                    <h2 class="mt-6 text-3xl font-bold tracking-tight text-slate-950 sm:text-4xl dark:text-white">พร้อมเริ่มต้นดูแลสุขภาพไปด้วยกัน</h2>
                    <p class="mx-auto mt-4 max-w-2xl leading-7 text-slate-600 dark:text-slate-400">เข้าสู่ระบบเพื่อส่งหลักฐานจำนวนก้าว ติดตาม WellPoint และเลือกเข้าร่วมอันดับสุขภาพขององค์กร</p>
                    <div class="mt-8 flex flex-col justify-center gap-3 sm:flex-row">
                        @auth
                            <flux:button :href="route('dashboard')" wire:navigate variant="primary" icon="house" class="h-12 justify-center px-6">เข้าสู่หน้าหลัก</flux:button>
                        @else
                            <flux:button :href="route('login')" wire:navigate variant="primary" class="h-12 justify-center px-6">เข้าสู่ระบบ</flux:button>

                            @if (Route::has('register'))
                                <flux:button :href="route('register')" wire:navigate variant="outline" class="h-12 justify-center px-6">สมัครเข้าร่วมโครงการ</flux:button>
                            @endif
                        @endauth
                    </div>
                </div>
            </section>
        </main>

        <footer class="border-t border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
            <div class="mx-auto flex max-w-7xl flex-col gap-5 px-5 py-8 sm:px-8 md:flex-row md:items-center md:justify-between">
                <div>
                    <x-app-logo href="{{ route('home') }}" />
                    <p class="mt-2 text-sm text-slate-500 dark:text-slate-400">คณะวิทยาการจัดการ มหาวิทยาลัยสงขลานครินทร์</p>
                </div>
                <div class="flex flex-wrap gap-x-5 gap-y-2 text-sm text-slate-500 dark:text-slate-400">
                    <a href="#concept" class="transition hover:text-brand-700 dark:hover:text-brand-300">แนวคิด</a>
                    <a href="#how-it-works" class="transition hover:text-brand-700 dark:hover:text-brand-300">วิธีทำงาน</a>
                    <a href="#privacy" class="transition hover:text-brand-700 dark:hover:text-brand-300">ความเป็นส่วนตัว</a>
                </div>
            </div>
        </footer>

        <x-pwa-status />

        @fluxScripts
    </body>
</html>
