@php
    $evidenceRetentionDays = filter_var(
        config('wellpoint.evidence.retention_days'),
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1, 'max_range' => 36500]],
    );
@endphp

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="scroll-pt-24 scroll-smooth">
    <head>
        @include('partials.head', ['title' => 'ประกาศความเป็นส่วนตัว'])
        <meta name="description" content="ประกาศความเป็นส่วนตัวของ FMS WellPoint รายละเอียดข้อมูลที่เก็บ วัตถุประสงค์ ระยะเวลาเก็บ สิทธิ และช่องทางติดต่อ">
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
                    <p class="text-sm font-semibold text-brand-700 dark:text-brand-300">FMS WellPoint · ฉบับ 1.0</p>
                    <h1 class="health-title mt-2">ประกาศความเป็นส่วนตัว</h1>
                </div>
                <p class="max-w-3xl leading-7 text-slate-600 dark:text-slate-300">
                    ประกาศนี้อธิบายการเก็บรวบรวม ใช้ เปิดเผย และดูแลข้อมูลส่วนบุคคลในระบบ FMS WellPoint
                    สำหรับโครงการส่งเสริมสุขภาวะของบุคลากรคณะวิทยาการจัดการ มหาวิทยาลัยสงขลานครินทร์
                    โปรดอ่านร่วมกับนโยบายคุ้มครองข้อมูลส่วนบุคคลของมหาวิทยาลัย
                </p>
                <p class="text-sm text-slate-500 dark:text-slate-400">มีผลและปรับปรุงล่าสุด: 21 ธันวาคม 2569</p>
                <nav aria-label="สารบัญประกาศ" class="flex flex-wrap gap-2">
                    @foreach ([
                        ['controller', 'ผู้ควบคุมข้อมูล'],
                        ['data', 'ข้อมูลที่เก็บ'],
                        ['purposes', 'วัตถุประสงค์'],
                        ['sharing', 'การเปิดเผย'],
                        ['retention', 'ระยะเวลาเก็บ'],
                        ['rights', 'สิทธิของคุณ'],
                    ] as [$section, $label])
                        <a href="#{{ $section }}" class="rounded-full bg-white px-3 py-2 text-sm font-semibold text-brand-700 ring-1 ring-slate-200 hover:bg-brand-50 dark:bg-slate-900 dark:text-brand-300 dark:ring-slate-700 dark:hover:bg-brand-950">{{ $label }}</a>
                    @endforeach
                </nav>
            </header>

            <section id="controller" class="health-card grid gap-5 lg:grid-cols-2">
                <div>
                    <h2 class="health-heading"><flux:icon.shield-check class="size-5 text-brand-600" />ผู้ควบคุมข้อมูลส่วนบุคคล</h2>
                    <div class="mt-3 grid gap-2 text-sm leading-6 text-slate-600 dark:text-slate-300">
                        <p><strong class="text-slate-900 dark:text-white">มหาวิทยาลัยสงขลานครินทร์ โดยคณะวิทยาการจัดการ</strong></p>
                        <address class="not-italic">15 ถนนกาญจนวณิชย์ อำเภอหาดใหญ่ จังหวัดสงขลา 90112</address>
                        <p>อีเมล: <a href="mailto:fms-info@group.psu.ac.th" class="font-semibold text-brand-700 hover:underline dark:text-brand-300">fms-info@group.psu.ac.th</a></p>
                        <p>โทรศัพท์งานยุทธศาสตร์ฯ: <a href="tel:+6674287825" class="font-semibold text-brand-700 hover:underline dark:text-brand-300">0 7428 7825</a></p>
                    </div>
                </div>
                <div>
                    <h2 class="health-heading"><flux:icon.shield-check class="size-5 text-brand-600" />เจ้าหน้าที่คุ้มครองข้อมูลส่วนบุคคล (DPO)</h2>
                    <div class="mt-3 grid gap-2 text-sm leading-6 text-slate-600 dark:text-slate-300">
                        <p>มหาวิทยาลัยสงขลานครินทร์</p>
                        <p>อีเมล: <a href="mailto:dpo@psu.ac.th" class="font-semibold text-brand-700 hover:underline dark:text-brand-300">dpo@psu.ac.th</a></p>
                        <p>โทรศัพท์: 0 7428 2241–43</p>
                        <a href="https://dg.psu.ac.th/index.php/data" target="_blank" rel="noopener" class="project-link w-fit">ศูนย์ข้อมูลส่วนบุคคลของมหาวิทยาลัย <flux:icon.arrow-right class="size-4" /></a>
                    </div>
                </div>
            </section>

            <section id="data" class="health-card">
                <h2 class="health-heading"><flux:icon.clipboard-document-list class="size-5 text-brand-600" />ข้อมูลที่ระบบเก็บและแหล่งที่มา</h2>
                <div class="mt-5 grid gap-5 md:grid-cols-2">
                    @foreach ([
                        ['บัญชีและองค์กร', 'ชื่อ อีเมล รหัสบุคลากร หน่วยงาน สถานะบัญชี บทบาท และข้อมูลที่ได้รับจากระบบยืนยันตัวตน PSU'],
                        ['สุขภาวะและกิจกรรม', 'วันที่กิจกรรม จำนวนก้าว เป้าหมาย การเข้าร่วมกิจกรรมหรือภารกิจ ผลการตรวจ และความก้าวหน้า'],
                        ['หลักฐานและ OCR', 'ภาพที่อัปโหลด ชื่อและขนาดไฟล์ วันที่ ผู้ให้บริการสุขภาพ ค่าแฮช ข้อมูลที่ OCR อ่านได้ และสัญญาณความเสี่ยง'],
                        ['คะแนนและรางวัล', 'กระเป๋าคะแนน รายการรับหรือใช้คะแนน เหรียญ รางวัล การแลกและการรับรางวัล'],
                        ['การตั้งค่าและการติดต่อ', 'ชื่อที่แสดง ความยินยอมอันดับ การแจ้งเตือน Web Push คำร้องช่วยเหลือ และคำขอเกี่ยวกับข้อมูล'],
                        ['ข้อมูลทางเทคนิคและความปลอดภัย', 'เซสชัน ที่อยู่ IP บันทึกเหตุการณ์ อุปกรณ์ เบราว์เซอร์ passkey public credential และข้อมูลการใช้งาน AI'],
                    ] as [$title, $body])
                        <div class="rounded-2xl bg-slate-50 p-4 ring-1 ring-slate-200 dark:bg-slate-950/60 dark:ring-slate-700">
                            <h3 class="font-bold">{{ $title }}</h3>
                            <p class="mt-1 text-sm leading-6 text-slate-600 dark:text-slate-300">{{ $body }}</p>
                        </div>
                    @endforeach
                </div>
                <p class="mt-5 text-sm leading-6 text-slate-600 dark:text-slate-300">
                    ระบบได้รับข้อมูลจากคุณโดยตรง จากผู้ดูแลที่ตรวจหลักฐาน จากระบบยืนยันตัวตนของมหาวิทยาลัย
                    และจากอุปกรณ์หรือเบราว์เซอร์ของคุณ ระบบไม่รับภาพใบหน้า ลายนิ้วมือ หรือข้อมูลชีวมิติที่อุปกรณ์ใช้ปลดล็อก passkey
                </p>
            </section>

            <section id="purposes" class="health-card">
                <h2 class="health-heading"><flux:icon.activity class="size-5 text-brand-600" />วัตถุประสงค์และฐานการประมวลผล</h2>
                <div class="mt-5 overflow-x-auto rounded-2xl ring-1 ring-slate-200 dark:ring-slate-700">
                    <table class="w-full min-w-[42rem] text-left text-sm">
                        <thead class="bg-slate-100 text-slate-800 dark:bg-slate-800 dark:text-slate-100">
                            <tr><th class="p-4">กิจกรรม</th><th class="p-4">วัตถุประสงค์</th><th class="p-4">ฐานที่ใช้</th></tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200 dark:divide-slate-700">
                            <tr><td class="p-4 font-semibold">บัญชีและการเข้าร่วม</td><td class="p-4">ยืนยันตัวตน จัดสิทธิ์ ดำเนินโครงการ และติดต่อสมาชิก</td><td class="p-4">การดำเนินการตามคำขอเข้าร่วม ภารกิจของหน่วยงาน และประโยชน์โดยชอบด้วยกฎหมาย</td></tr>
                            <tr><td class="p-4 font-semibold">หลักฐานและคะแนน</td><td class="p-4">ตรวจจำนวนก้าวหรือกิจกรรม ป้องกันการส่งซ้ำ คำนวณคะแนน และจัดการข้อโต้แย้ง</td><td class="p-4">การดำเนินโครงการ และความยินยอมโดยชัดแจ้งหรือข้อยกเว้นตามกฎหมายเมื่อข้อมูลเข้าข่ายข้อมูลสุขภาพ</td></tr>
                            <tr><td class="p-4 font-semibold">อันดับ การแจ้งเตือน และ AI</td><td class="p-4">แสดงอันดับ ส่งข่าวหรือผลตรวจ และให้คำแนะนำหรือช่วยอ่านภาพเมื่อคุณเลือกใช้</td><td class="p-4">ความยินยอม ซึ่งถอนได้โดยไม่กระทบการประมวลผลที่เกิดขึ้นก่อนถอน</td></tr>
                            <tr><td class="p-4 font-semibold">ความปลอดภัยและตรวจสอบ</td><td class="p-4">ป้องกันการทุจริต รักษาความปลอดภัย ตรวจสอบเหตุการณ์ และปฏิบัติตามกฎหมาย</td><td class="p-4">หน้าที่ตามกฎหมายและประโยชน์โดยชอบด้วยกฎหมายของหน่วยงานและสมาชิก</td></tr>
                        </tbody>
                    </table>
                </div>
                <p class="mt-4 text-sm leading-6 text-slate-600 dark:text-slate-300">ข้อมูลที่จำเป็นสำหรับบัญชี การตรวจหลักฐาน และการให้คะแนนต้องใช้เพื่อให้บริการส่วนนั้น หากไม่ให้ข้อมูล คุณยังอาจเข้าดูข้อมูลทั่วไปได้ แต่ไม่สามารถใช้ฟังก์ชันที่ต้องอาศัยข้อมูลดังกล่าว ระบบนี้ไม่ใช่บริการรักษาพยาบาลและไม่ใช้ข้อมูลเพื่อวินิจฉัยโรค</p>
            </section>

            <section id="sharing" class="health-card grid gap-5 lg:grid-cols-2">
                <div>
                    <h2 class="health-heading"><flux:icon.users class="size-5 text-brand-600" />ผู้ที่อาจได้รับหรือเข้าถึงข้อมูล</h2>
                    <ul class="mt-3 grid list-disc gap-2 ps-5 text-sm leading-6 text-slate-600 dark:text-slate-300">
                        <li>เจ้าหน้าที่และผู้ตรวจหลักฐานของโครงการตามสิทธิ์ที่ได้รับ</li>
                        <li>หน่วยงานของมหาวิทยาลัยที่ดูแลบัญชี ความปลอดภัย กฎหมาย หรือข้อร้องเรียน</li>
                        <li>ผู้ให้บริการระบบ โฮสติ้ง อีเมล Web Push หรือ AI เฉพาะส่วนที่จำเป็นและตามคำสั่งของมหาวิทยาลัย</li>
                        <li>หน่วยงานรัฐหรือบุคคลอื่นเมื่อกฎหมายกำหนด หรือเมื่อจำเป็นต่อการก่อตั้งและใช้สิทธิเรียกร้อง</li>
                    </ul>
                </div>
                <div>
                    <h2 class="health-heading"><flux:icon.information-circle class="size-5 text-brand-600" />การเผยแพร่และการโอนไปต่างประเทศ</h2>
                    <div class="mt-3 grid gap-3 text-sm leading-6 text-slate-600 dark:text-slate-300">
                        <p>ระบบไม่ขายข้อมูลส่วนบุคคล ภาพหลักฐานไม่แสดงต่อสาธารณะ และชื่อหรือคะแนนจะแสดงบนอันดับเมื่อคุณเลือกเข้าร่วมเท่านั้น</p>
                        <p>หากผู้ให้บริการภายนอกประมวลผลข้อมูลนอกประเทศไทย มหาวิทยาลัยต้องตรวจประเทศปลายทาง สัญญา และมาตรการคุ้มครองที่เหมาะสมก่อนเปิดใช้งานบริการนั้น</p>
                    </div>
                </div>
            </section>

            <section id="retention" class="health-card">
                <h2 class="health-heading"><flux:icon.calendar-days class="size-5 text-brand-600" />ระยะเวลาเก็บและการลบ</h2>
                <div class="mt-5 grid gap-4 md:grid-cols-2">
                    <div class="rounded-2xl bg-slate-50 p-4 dark:bg-slate-950/60">
                        <h3 class="font-bold">ภาพหลักฐานและข้อมูล OCR</h3>
                        @if($evidenceRetentionDays !== false)
                            <p class="mt-1 text-sm leading-6 text-slate-600 dark:text-slate-300">เมื่อหลักฐานได้รับการอนุมัติหรือปฏิเสธ ระบบจะนำภาพและรายละเอียด OCR ออกจากการเข้าถึงหลังพ้น {{ number_format($evidenceRetentionDays) }} วัน โดยเก็บผลตรวจและข้อมูลที่จำเป็นสำหรับคะแนนหรือป้องกันการส่งซ้ำตามความจำเป็น</p>
                        @else
                            <p class="mt-1 text-sm leading-6 text-amber-800 dark:text-amber-300">ขณะนี้โครงการยังไม่ได้ประกาศจำนวนวันเก็บภาพหลักฐาน และระบบยังไม่ลบภาพตามอายุโดยอัตโนมัติ เจ้าของโครงการและ DPO ต้องอนุมัติระยะเวลาก่อนเปิดใช้งานจริง</p>
                        @endif
                    </div>
                    <div class="rounded-2xl bg-slate-50 p-4 dark:bg-slate-950/60">
                        <h3 class="font-bold">บัญชี คะแนน รางวัล และบันทึกตรวจสอบ</h3>
                        <p class="mt-1 text-sm leading-6 text-slate-600 dark:text-slate-300">เก็บระหว่างการเข้าร่วมและต่อไปเท่าที่จำเป็นต่อการตรวจสอบบัญชี การรับรางวัล ข้อพิพาท ความปลอดภัย หรือหน้าที่ตามกฎหมาย เมื่อไม่จำเป็นจะลบ ทำลาย หรือทำให้ไม่สามารถระบุตัวบุคคลได้</p>
                    </div>
                </div>
                <p class="mt-4 text-sm leading-6 text-slate-600 dark:text-slate-300">การขอลบบัญชีอาจต้องตรวจรายการคะแนนหรือรางวัลก่อน ข้อมูลธุรกรรมบางรายการอาจต้องคงไว้ตามกฎหมายหรือเพื่อป้องกันการทุจริต โดยจำกัดการเข้าถึงและไม่ใช้เพื่อวัตถุประสงค์ใหม่ การลบในระบบหลักอาจไม่ทำลายสำเนาสำรองย้อนหลังทันที หากมีการกู้คืน หน่วยงานต้องไม่นำข้อมูลที่อนุมัติให้ลบแล้วกลับมาใช้งานตามปกติและต้องดำเนินการลบซ้ำตามกระบวนการ</p>
            </section>

            <section class="health-card grid gap-5 lg:grid-cols-2">
                <div>
                    <h2 class="health-heading"><flux:icon.smartphone class="size-5 text-brand-600" />คุกกี้ อุปกรณ์ และโหมดออฟไลน์</h2>
                    <p class="mt-3 text-sm leading-6 text-slate-600 dark:text-slate-300">ระบบใช้คุกกี้และพื้นที่จัดเก็บที่จำเป็นสำหรับการเข้าสู่ระบบ ความปลอดภัย ธีม และการทำงานของแอป โดยไม่ใช้คุกกี้โฆษณา โหมดออฟไลน์จะเก็บภาพที่รอส่งและสำเนาข้อมูลล่าสุดไว้ในเบราว์เซอร์หลังคุณยืนยันใช้อุปกรณ์ส่วนตัว คุณล้างข้อมูลนี้ได้จากหน้าออฟไลน์หรือเมื่อออกจากระบบ</p>
                </div>
                <div>
                    <h2 class="health-heading"><flux:icon.sparkles class="size-5 text-brand-600" />OCR, AI และการตัดสินใจ</h2>
                    <p class="mt-3 text-sm leading-6 text-slate-600 dark:text-slate-300">OCR บนอุปกรณ์ช่วยอ่านวันที่และจำนวนก้าว ส่วน AI ภายนอกจะทำงานเฉพาะเมื่อเปิดใช้และคุณยินยอม ข้อเสนอจากระบบและสัญญาณความเสี่ยงเป็นเครื่องมือช่วยเจ้าหน้าที่ ไม่ใช่การตัดสินผลที่มีผลต่อสิทธิของคุณโดยอัตโนมัติเพียงอย่างเดียว คุณแก้ข้อมูลก่อนส่งและขอให้เจ้าหน้าที่ทบทวนได้</p>
                </div>
            </section>

            <section id="rights" class="health-card">
                <h2 class="health-heading"><flux:icon.key class="size-5 text-brand-600" />สิทธิของเจ้าของข้อมูล</h2>
                <p class="mt-3 text-sm leading-6 text-slate-600 dark:text-slate-300">ภายใต้เงื่อนไขของกฎหมาย คุณอาจขอเข้าถึงและรับสำเนา แก้ไข โอน คัดค้าน ระงับการใช้ ลบหรือทำลายข้อมูล ถอนความยินยอม และร้องเรียนต่อสำนักงานคณะกรรมการคุ้มครองข้อมูลส่วนบุคคลได้ การถอนความยินยอมไม่กระทบการประมวลผลที่ชอบด้วยกฎหมายก่อนถอน หน่วยงานจะตรวจสอบตัวตนและแจ้งผลตามกรอบกฎหมาย โดยทั่วไปภายใน 30 วันนับแต่ได้รับคำขอที่สมบูรณ์</p>
                <div class="mt-5 flex flex-wrap gap-3">
                    @auth
                        <a href="{{ route('privacy.index') }}" class="project-button"><flux:icon.adjustments-horizontal class="size-4.5" />จัดการความยินยอมและส่งคำขอลบ</a>
                    @else
                        <a href="{{ route('login') }}" class="project-button">เข้าสู่ระบบเพื่อจัดการข้อมูล</a>
                    @endauth
                    <a href="mailto:dpo@psu.ac.th" class="project-link rounded-full px-3">ติดต่อ DPO เพื่อใช้สิทธิอื่น</a>
                    <a href="https://www.pdpc.or.th/" target="_blank" rel="noopener" class="project-link rounded-full px-3">สำนักงานคณะกรรมการคุ้มครองข้อมูลส่วนบุคคล</a>
                </div>
            </section>

            <section class="health-card">
                <h2 class="health-heading"><flux:icon.document-text class="size-5 text-brand-600" />การรักษาความปลอดภัยและการเปลี่ยนแปลงประกาศ</h2>
                <p class="mt-3 text-sm leading-6 text-slate-600 dark:text-slate-300">ระบบจำกัดสิทธิ์ตามบทบาท ใช้ลิงก์ลงนามสำหรับไฟล์ส่วนตัว เข้ารหัสข้อมูลลับของ Web Push บันทึกการดำเนินการสำคัญ และตรวจสอบการเข้าถึงตามความจำเป็น อย่างไรก็ตาม ไม่มีระบบใดป้องกันความเสี่ยงได้ทั้งหมด หากสงสัยว่าข้อมูลรั่วไหล โปรดติดต่อ DPO ทันที</p>
                <p class="mt-3 text-sm leading-6 text-slate-600 dark:text-slate-300">เมื่อวัตถุประสงค์ ผู้รับข้อมูล เทคโนโลยี หรือระยะเวลาเก็บเปลี่ยนแปลง โครงการจะปรับเลขฉบับและวันที่บนหน้านี้ หากการเปลี่ยนแปลงต้องอาศัยความยินยอมใหม่ ระบบจะขอความยินยอมก่อนดำเนินการ</p>
                <a href="https://www.psu.ac.th/files/gdpr/GDPR1TH.pdf" target="_blank" rel="noopener" class="project-link mt-4 w-fit">อ่านนโยบายคุ้มครองข้อมูลส่วนบุคคลของมหาวิทยาลัย <flux:icon.arrow-right class="size-4" /></a>
            </section>
        </main>

        <footer class="px-4 py-8 text-center text-sm text-slate-500 dark:text-slate-400">
            FMS WellPoint · ประกาศความเป็นส่วนตัวฉบับ 1.0
        </footer>

        <x-pwa-status />
        @fluxScripts
    </body>
</html>
