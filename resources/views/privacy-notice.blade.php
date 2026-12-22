<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="scroll-pt-24 scroll-smooth">
    <head>
        @include('partials.head', ['title' => 'ประกาศความเป็นส่วนตัว'])
        <meta name="description" content="ประกาศความเป็นส่วนตัวฉบับย่อของ FMS WellPoint สรุปข้อมูลที่เก็บ การใช้งาน ระยะเวลาเก็บ สิทธิ และช่องทางติดต่อ">
    </head>
    <body class="health-background min-h-screen text-slate-900 dark:text-white">
        <x-loading-screen />

        <header class="sticky top-0 z-50 border-b border-white/60 bg-[#f3f7f6]/85 backdrop-blur-xl dark:border-white/5 dark:bg-slate-950/85">
            <div class="mx-auto flex min-h-16 max-w-5xl flex-wrap items-center justify-between gap-2 px-4 py-2 sm:px-8">
                <x-app-logo href="{{ route('home') }}" class="min-h-11 min-w-0 me-0 [&>div:last-child]:text-base [&>div:last-child]:font-bold" />
                <nav aria-label="ทางลัด" class="flex items-center gap-2">
                    <x-appearance-menu />
                    <a href="{{ route('home') }}#privacy" class="project-link min-h-11 rounded-full px-3">
                        <flux:icon.arrow-left class="size-4.5" /> กลับหน้าแรก
                    </a>
                    @auth
                        <a href="{{ route('privacy.index') }}" class="project-button">จัดการข้อมูลของฉัน</a>
                    @else
                        <a href="{{ route('login') }}" class="project-button">เข้าสู่ระบบ</a>
                    @endauth
                </nav>
            </div>
        </header>

        <main class="mx-auto grid max-w-5xl gap-6 px-4 py-8 sm:px-8 sm:py-12">
            <header class="grid gap-4">
                <div>
                    <p class="text-sm font-semibold text-brand-700 dark:text-brand-300">FMS WellPoint · ฉบับย่อ 1.1</p>
                    <h1 class="health-title mt-2">ประกาศความเป็นส่วนตัว (ฉบับย่อ)</h1>
                </div>
                <p class="max-w-3xl leading-7 text-slate-600 dark:text-slate-300">
                    FMS WellPoint เก็บและใช้ข้อมูลเท่าที่จำเป็นสำหรับโครงการส่งเสริมสุขภาวะของบุคลากร
                    คณะวิทยาการจัดการ มหาวิทยาลัยสงขลานครินทร์ หน้านี้สรุปสาระสำคัญที่คุณควรรู้
                </p>
                <p class="text-sm text-slate-500 dark:text-slate-400">ปรับปรุงล่าสุด: 22 ธันวาคม 2569</p>
                <nav aria-label="สารบัญประกาศ" class="flex flex-wrap gap-2">
                    @foreach ([
                        ['data', 'ข้อมูลและการใช้งาน'],
                        ['sharing', 'ผู้เข้าถึงข้อมูล'],
                        ['retention', 'ระยะเวลาเก็บ'],
                        ['rights', 'สิทธิของคุณ'],
                    ] as [$section, $label])
                        <a href="#{{ $section }}" class="rounded-full bg-white px-3 py-2 text-sm font-semibold text-brand-700 ring-1 ring-slate-200 hover:bg-brand-50 dark:bg-slate-900 dark:text-brand-300 dark:ring-slate-700 dark:hover:bg-brand-950">{{ $label }}</a>
                    @endforeach
                </nav>
            </header>

            <section id="data" class="health-card">
                <h2 class="health-heading"><flux:icon.clipboard-document-list class="size-5 text-brand-600" />ข้อมูลที่เก็บและนำไปใช้อย่างไร</h2>
                <ul class="mt-4 grid list-disc gap-2 ps-5 text-sm leading-6 text-slate-600 dark:text-slate-300">
                    <li><strong class="text-slate-900 dark:text-white">ข้อมูลบัญชี:</strong> ชื่อ อีเมล รหัสบุคลากร และหน่วยงาน เพื่อยืนยันตัวตนและจัดสิทธิ์ใช้งาน</li>
                    <li><strong class="text-slate-900 dark:text-white">ข้อมูลกิจกรรม:</strong> จำนวนก้าว ภาพหลักฐาน ผล OCR คะแนนและรางวัล เพื่อตรวจผลและดำเนินโครงการ</li>
                    <li><strong class="text-slate-900 dark:text-white">ข้อมูลการตั้งค่าและการใช้งาน:</strong> ความยินยอม การแจ้งเตือน และบันทึกทางเทคนิค เพื่อให้บริการและรักษาความปลอดภัย</li>
                </ul>
                <p class="mt-4 text-sm leading-6 text-slate-600 dark:text-slate-300">ระบบไม่ใช้ข้อมูลเพื่อวินิจฉัยหรือรักษาโรค และจะแสดงชื่อหรือคะแนนบนอันดับเมื่อคุณเลือกเข้าร่วมเท่านั้น</p>
            </section>

            <section id="sharing" class="health-card">
                <h2 class="health-heading"><flux:icon.users class="size-5 text-brand-600" />ใครเข้าถึงข้อมูลได้</h2>
                <p class="mt-3 text-sm leading-6 text-slate-600 dark:text-slate-300">เฉพาะเจ้าหน้าที่โครงการ ผู้ตรวจหลักฐาน หน่วยงานมหาวิทยาลัย และผู้ให้บริการระบบที่เกี่ยวข้องตามหน้าที่ หรือหน่วยงานที่กฎหมายกำหนด ระบบไม่ขายข้อมูลส่วนบุคคลและไม่เผยแพร่ภาพหลักฐานต่อสาธารณะ</p>
            </section>

            <section id="retention" class="health-card">
                <h2 class="health-heading"><flux:icon.calendar-days class="size-5 text-brand-600" />ระยะเวลาเก็บและการลบ</h2>
                <div class="mt-5 rounded-2xl bg-slate-50 p-4 dark:bg-slate-950/60">
                    <h3 class="font-bold">ข้อมูลทั้งหมดในระบบ</h3>
                    <p class="mt-1 text-sm leading-6 text-slate-600 dark:text-slate-300">
                        ระบบจัดเก็บข้อมูลส่วนบุคคลเฉพาะตลอดระยะเวลาที่โครงการดำเนินอยู่เท่านั้น ครอบคลุมข้อมูลบัญชี ข้อมูลสุขภาพ คะแนน รางวัล ภาพหลักฐาน ข้อมูล OCR ข้อมูลการติดต่อ และบันทึกการใช้งาน
                    </p>
                    <p class="mt-2 text-sm leading-6 text-slate-600 dark:text-slate-300">
                        เมื่อสิ้นสุดโครงการ ระบบจะลบ ทำลาย หรือทำให้ข้อมูลไม่สามารถระบุตัวบุคคลได้ และจะไม่นำข้อมูลไปใช้ต่อในวัตถุประสงค์อื่น
                    </p>
                </div>
            </section>

            <section id="rights" class="health-card">
                <h2 class="health-heading"><flux:icon.key class="size-5 text-brand-600" />สิทธิของเจ้าของข้อมูล</h2>
                <p class="mt-3 text-sm leading-6 text-slate-600 dark:text-slate-300">คุณขอเข้าถึง รับสำเนา แก้ไข ลบ ระงับหรือคัดค้านการใช้ข้อมูล ถอนความยินยอม และร้องเรียนได้ตามกฎหมาย</p>
                <div class="mt-4 rounded-2xl bg-slate-50 p-4 text-sm leading-6 text-slate-600 dark:bg-slate-950/60 dark:text-slate-300">
                    <p><strong class="text-slate-900 dark:text-white">ผู้ควบคุมข้อมูล:</strong> มหาวิทยาลัยสงขลานครินทร์ โดยคณะวิทยาการจัดการ</p>
                    <p>ติดต่อโครงการ: <a href="mailto:fms-info@group.psu.ac.th" class="font-semibold text-brand-700 hover:underline dark:text-brand-300">fms-info@group.psu.ac.th</a> · <a href="tel:+6674287825" class="font-semibold text-brand-700 hover:underline dark:text-brand-300">0 7428 7825</a></p>
                    <p>ติดต่อ DPO: <a href="mailto:dpo@psu.ac.th" class="font-semibold text-brand-700 hover:underline dark:text-brand-300">dpo@psu.ac.th</a> · 0 7428 2241–43</p>
                </div>
                <div class="mt-5 flex flex-wrap gap-3">
                    @auth
                        <a href="{{ route('privacy.index') }}" class="project-button"><flux:icon.adjustments-horizontal class="size-4.5" />จัดการความยินยอมและส่งคำขอลบ</a>
                    @else
                        <a href="{{ route('login') }}" class="project-button">เข้าสู่ระบบเพื่อจัดการข้อมูล</a>
                    @endauth
                    <a href="mailto:dpo@psu.ac.th" class="project-link rounded-full px-3">ติดต่อ DPO เพื่อใช้สิทธิอื่น</a>
                    <a href="https://www.psu.ac.th/files/gdpr/GDPR1TH.pdf" target="_blank" rel="noopener" class="project-link rounded-full px-3">นโยบายความเป็นส่วนตัวฉบับเต็มของมหาวิทยาลัย</a>
                </div>
            </section>
        </main>

        <footer class="px-4 py-8 text-center text-sm text-slate-500 dark:text-slate-400">
            FMS WellPoint · ประกาศความเป็นส่วนตัวฉบับย่อ 1.1
        </footer>

        <x-pwa-status />
        @fluxScripts
    </body>
</html>
