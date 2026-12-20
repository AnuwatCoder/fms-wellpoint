<div x-data="pwaStatus" x-cloak>
    <div
        x-show="!online || syncLabel"
        role="status"
        class="fixed inset-x-3 top-3 z-[70] mx-auto flex max-w-xl items-center justify-center gap-2 rounded-2xl bg-slate-950 px-4 py-3 text-center text-sm font-medium text-white shadow-xl dark:bg-white dark:text-slate-950"
    >
        <flux:icon.info class="size-4 shrink-0" />
        <span x-text="online ? syncLabel : (ready ? 'ออฟไลน์ · ' + (syncLabel || 'ดูข้อมูลล่าสุดและเก็บหลักฐานได้') : 'ออฟไลน์ · ยังไม่ได้เปิดการเก็บข้อมูลในเครื่อง')"></span>
        <a class="shrink-0 underline" href="/offline.html">ดูคิว</a>
    </div>

    <div
        x-show="installPrompt || updateReady"
        class="fixed bottom-28 right-3 z-[60] w-[min(24rem,calc(100vw-1.5rem))] rounded-3xl border border-brand-200/80 bg-white/95 p-4 shadow-2xl backdrop-blur-xl lg:bottom-4 dark:border-brand-800 dark:bg-slate-900/95"
    >
        <div class="flex items-start gap-3">
            <div class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-brand-100 text-brand-700 dark:bg-brand-950 dark:text-brand-300">
                <flux:icon.smartphone class="size-5" />
            </div>
            <div class="min-w-0 flex-1">
                <p class="font-semibold" x-text="updateReady ? 'มีเวอร์ชันใหม่พร้อมใช้' : 'ติดตั้ง FMS WellPoint'"></p>
                <p class="mt-1 text-sm text-slate-500 dark:text-slate-400" x-text="updateReady ? 'อัปเดตเพื่อรับการปรับปรุงล่าสุด' : 'เพิ่มแอปไว้บนหน้าจอหลักเพื่อเปิดใช้งานได้รวดเร็ว'"></p>
                <div class="mt-3 flex gap-2">
                    <flux:button x-show="installPrompt && !updateReady" x-on:click="install" size="sm" variant="primary">ติดตั้งแอป</flux:button>
                    <flux:button x-show="updateReady" x-on:click="update" size="sm" variant="primary">อัปเดตตอนนี้</flux:button>
                    <flux:button x-on:click="installPrompt = null; updateReady = false" size="sm" variant="ghost">ภายหลัง</flux:button>
                </div>
            </div>
        </div>
    </div>
</div>
