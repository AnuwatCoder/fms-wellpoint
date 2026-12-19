<flux:dropdown align="end">
    <button
        type="button"
        aria-label="เปลี่ยนโหมดสี"
        title="เปลี่ยนโหมดสี"
        class="grid size-11 place-items-center rounded-full bg-white text-brand-700 transition hover:bg-brand-50 dark:bg-slate-900 dark:text-brand-300 dark:hover:bg-brand-900"
    >
        <flux:icon.sun class="size-5.5 dark:hidden" />
        <flux:icon.moon class="hidden size-5.5 dark:block" />
    </button>

    <flux:menu aria-label="โหมดสี">
        <flux:menu.radio.group x-data x-model="$flux.appearance">
            <flux:menu.radio value="light" icon:trailing="sun">{{ __('Light') }}</flux:menu.radio>
            <flux:menu.radio value="dark" icon:trailing="moon">{{ __('Dark') }}</flux:menu.radio>
            <flux:menu.radio value="system" icon:trailing="computer-desktop">{{ __('System') }}</flux:menu.radio>
        </flux:menu.radio.group>
    </flux:menu>
</flux:dropdown>
