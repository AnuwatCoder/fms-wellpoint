<a {{ $attributes->class('flex min-h-12 flex-wrap items-center justify-between gap-x-3 gap-y-1 rounded-2xl bg-indigo-50 px-4 py-2 text-sm text-indigo-800 ring-1 ring-inset ring-indigo-100 transition-colors hover:bg-indigo-100 dark:bg-indigo-400/10 dark:text-indigo-200 dark:ring-indigo-400/20 dark:hover:bg-indigo-400/20') }}>
    <span class="inline-flex items-center gap-1.5 text-xs font-semibold">
        <flux:icon.shield-check class="size-4" />
        ผู้ดูแลระบบ
    </span>
    <span class="inline-flex items-center gap-1.5 font-semibold">
        {{ $slot }}
        <flux:icon.arrow-right class="size-4" />
    </span>
</a>
