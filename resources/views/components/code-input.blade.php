@props(['pickup' => false])

<div class="grid min-w-0 gap-2" data-code-input>
    @if ($pickup)
        <label class="relative mb-2 cursor-pointer justify-items-center gap-2! rounded-xl border-2 border-dashed border-brand-300 bg-brand-50 px-3 py-5 text-brand-800 hover:bg-brand-100 focus-within:ring-2 focus-within:ring-brand-500 dark:border-brand-700 dark:bg-brand-950 dark:text-brand-200">
            <flux:icon.qr-code class="size-10" />
            ถ่ายภาพหรือเลือกรูป QR
            <input type="file" accept="image/*" data-scan class="absolute inset-0 size-full! cursor-pointer opacity-0">
        </label>
    @else
        <label>ถ่ายภาพหรือเลือกภาพ QR
            <input type="file" accept="image/*" data-scan>
        </label>
    @endif
    <label>{{ $pickup ? 'หรือกรอกรหัสรับของ 32 ตัว' : 'รหัสจาก QR หรือกรอกรหัสเอง' }}
        <input name="code" required maxlength="32" minlength="32" autocomplete="off" autocapitalize="characters" spellcheck="false">
    </label>
    <span role="status" class="text-sm text-brand-700 dark:text-brand-300"></span>
</div>
