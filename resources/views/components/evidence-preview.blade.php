<flux:modal name="evidence-preview" class="w-full min-w-0 max-w-3xl p-4!" x-on:close="preview = null" :closable="false">
    <div class="flex items-center justify-between gap-3">
        <div class="min-w-0">
            <flux:heading class="truncate" x-text="preview?.member"></flux:heading>
            <flux:text>หลักฐานวันที่ <span x-text="preview?.date"></span></flux:text>
        </div>
        <flux:modal.close>
            <flux:button icon="x-mark" variant="ghost">ปิด</flux:button>
        </flux:modal.close>
    </div>
    <template x-if="preview">
        <div class="mt-3" x-data="{ zoomed: false, failed: false }">
            <p x-show="failed" role="alert" class="py-6 text-center text-sm">เปิดภาพไม่ได้ กรุณาโหลดหน้าใหม่แล้วลองอีกครั้ง</p>
            <div x-show="!failed" class="max-h-[70dvh] overflow-auto rounded-lg bg-slate-100 dark:bg-slate-950">
                <button
                    type="button"
                    class="block w-full"
                    x-on:click="zoomed = !zoomed"
                    x-bind:aria-label="zoomed ? 'ย่อภาพ' : 'ขยายภาพ'"
                >
                    <img
                        x-bind:src="preview.url"
                        x-bind:alt="'หลักฐานของ ' + preview.member"
                        x-on:error="failed = true"
                        x-bind:class="zoomed ? 'w-[150%] max-w-none cursor-zoom-out' : 'max-h-[70dvh] w-full cursor-zoom-in object-contain'"
                    >
                </button>
            </div>
            <flux:text x-show="!failed" class="mt-2 text-center" x-text="zoomed ? 'เลื่อนเพื่อดูรายละเอียด แตะภาพเพื่อย่อ' : 'แตะภาพเพื่อขยาย'"></flux:text>
        </div>
    </template>
</flux:modal>
