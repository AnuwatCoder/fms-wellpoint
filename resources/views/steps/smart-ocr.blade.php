<section class="mt-5 grid min-w-0 gap-3 rounded-3xl bg-indigo-50 p-4 text-sm leading-6 ring-1 ring-inset ring-indigo-100 dark:bg-indigo-950/50 dark:ring-indigo-900">
    <div class="flex items-center gap-2 text-indigo-800 dark:text-indigo-200">
        <flux:icon.sparkles class="size-5" />
        <h3 class="font-bold">AI Smart OCR</h3>
        <span class="ms-auto rounded-full bg-white px-2.5 text-xs leading-6 dark:bg-indigo-900">เลือกใช้ได้</span>
    </div>
    <p x-show="!cropUrl" class="text-slate-700 dark:text-slate-300">เลือกใช้ภาพที่ครอปเพื่อให้ AI ช่วยอ่านวันที่และแยกยอดก้าวจริงจากเป้าหมาย ภาพเต็มจะใช้ OCR ในเครื่องเท่านั้น</p>
    <template x-if="cropUrl && ready">
        <div class="grid min-w-0 gap-3">
            <figure class="grid gap-2">
                <figcaption class="font-semibold">ภาพครอปที่เลือกไว้</figcaption>
                <img x-bind:src="cropUrl" alt="ตรวจภาพที่จะส่งให้ AI" class="max-h-64 w-full rounded-xl bg-slate-950 object-contain">
            </figure>
            <template x-if="!reading">
                <div class="grid gap-3">
                    <p x-show="cropFile.size > 2097152">ภาพครอปเกิน 2 MB กรุณาครอปให้เล็กลงหรือกรอกข้อมูลเอง</p>
                    <label class="flex cursor-pointer items-start gap-3">
                        <input type="checkbox" x-model="consent" x-bind:disabled="aiBusy || cropFile.size > 2097152" class="mt-1 size-4 shrink-0 accent-indigo-700">
                        <span>ฉันตรวจและตัดข้อมูลส่วนตัวออกแล้ว ยินยอมให้ส่งภาพตัวอย่างด้านบนไปยังผู้ให้บริการ AI เพื่ออ่านก้าวและวันที่ในครั้งนี้</span>
                    </label>
                    <button type="button" x-on:click="smartOcr()" x-bind:disabled="!consent || aiBusy" class="project-button bg-indigo-700! text-white! hover:bg-indigo-800!">
                        <span x-text="aiBusy ? 'กำลังอ่านภาพ…' : 'ให้ AI อ่านภาพครอป'"></span>
                    </button>
                </div>
            </template>
            <p x-show="aiMessage" x-text="aiMessage" role="status"></p>
            <template x-if="reading">
                <div class="grid gap-3" aria-live="polite">
                    <div class="grid grid-cols-[auto_1fr_1fr] gap-2 rounded-2xl bg-white p-3 text-right text-xs tabular-nums dark:bg-slate-900">
                        <span></span><span>ในเครื่อง</span><strong class="text-indigo-700 dark:text-indigo-300">AI</strong>
                        <span class="text-start">ก้าว</span>
                        <span x-text="local?.steps?.toLocaleString('en-US') ?? '—'"></span>
                        <strong x-text="reading.steps?.toLocaleString('en-US') ?? '—'"></strong>
                        <span class="text-start">วันที่</span>
                        <span x-text="local?.date?.split('-').reverse().join('/') ?? '—'"></span>
                        <strong x-text="reading.date?.split('-').reverse().join('/') ?? '—'"></strong>
                    </div>
                    <p x-show="(local?.steps != null && reading.steps !== null && local.steps !== reading.steps) || (local?.date && reading.date && local.date !== reading.date)" class="font-semibold text-amber-800 dark:text-amber-200">ผลอ่านต่างกัน กรุณาเทียบกับภาพจริง</p>
                    <p>AI อาจอ่านผิดได้ ปุ่มนี้จะแทนที่เฉพาะช่องที่ AI อ่านได้ คุณยังแก้ไขก่อนส่งตรวจได้</p>
                    <button type="button" class="project-button" x-on:click="applyReading()" x-bind:disabled="applied" x-text="applied ? 'ใส่ข้อมูลแล้ว โปรดตรวจสอบ' : 'ใช้ผลจาก AI ในแบบฟอร์ม'"></button>
                </div>
            </template>
        </div>
    </template>
</section>
