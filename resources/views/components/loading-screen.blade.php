@persist('app-loading-screen')
    <div
        data-app-loading-screen
        x-cloak
        role="status"
        aria-live="polite"
        aria-label="กำลังโหลด WellPoint"
        x-data="{
            visible: true,
            showTimer: null,
            show() {
                clearTimeout(this.showTimer)
                this.showTimer = setTimeout(() => this.visible = true, 140)
            },
            showImmediately() {
                clearTimeout(this.showTimer)
                this.visible = true
            },
            hide() {
                clearTimeout(this.showTimer)
                this.visible = false
            },
        }"
        x-init="setTimeout(() => hide(), 420)"
        x-on:livewire:navigate.window="show()"
        x-on:livewire:navigated.window="hide()"
        x-on:pageshow.window="hide()"
        x-on:beforeunload.window="showImmediately()"
        x-on:submit.window="if (! $event.target.hasAttribute('wire:submit') && $event.target.target !== '_blank') showImmediately()"
        x-show="visible"
        x-transition:enter="transition duration-200 ease-out"
        x-transition:enter-start="opacity-0"
        x-transition:enter-end="opacity-100"
        x-transition:leave="transition duration-300 ease-in"
        x-transition:leave-start="opacity-100"
        x-transition:leave-end="opacity-0"
        class="app-loading-screen fixed inset-0 z-[100] grid place-items-center overflow-hidden px-6"
    >
        <div aria-hidden="true" class="app-loading-glow app-loading-glow-start"></div>
        <div aria-hidden="true" class="app-loading-glow app-loading-glow-end"></div>

        <div class="relative w-full max-w-sm text-center">
            <div aria-hidden="true" class="app-loading-motion mx-auto mb-7">
                <span class="app-loading-orbit"></span>

                <span class="app-loading-step app-loading-step-one">
                    <flux:icon.footprints class="size-5" />
                </span>
                <span class="app-loading-step app-loading-step-two">
                    <flux:icon.footprints class="size-4.5" />
                </span>
                <span class="app-loading-step app-loading-step-three">
                    <flux:icon.footprints class="size-4" />
                </span>

                <span class="app-loading-heart">
                    <span class="app-loading-heart-ring"></span>
                    <flux:icon.heart-pulse class="relative size-9" />
                </span>
            </div>

            <p class="text-lg font-bold tracking-tight text-slate-950 dark:text-white">
                กำลังเตรียมพื้นที่สุขภาพของคุณ
            </p>
            <p class="mt-2 text-sm leading-6 text-slate-600 dark:text-slate-300">
                ขยับร่างกายกันอีกนิด แล้วไปสะสมทุกก้าวด้วยกัน
            </p>

            <div aria-hidden="true" class="app-loading-progress mx-auto mt-6">
                <span></span>
            </div>

            <div aria-hidden="true" class="mt-5 flex items-center justify-center gap-2 text-xs font-semibold text-brand-700 dark:text-brand-300">
                <span>ก้าวเดิน</span>
                <span class="size-1 rounded-full bg-brand-400"></span>
                <span>สุขภาพ</span>
                <span class="size-1 rounded-full bg-sky-400"></span>
                <span>WellPoint</span>
            </div>
        </div>

        <span class="sr-only">กรุณารอสักครู่ ระบบกำลังโหลดข้อมูล</span>
    </div>
@endpersist
