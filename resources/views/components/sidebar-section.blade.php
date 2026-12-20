@props(['admin' => false, 'open' => false, 'label' => null, 'icon' => null])

<details name="wellpoint-navigation" class="group/section" @if ($open) open @endif>
    <summary @class([
        'flex min-h-11 cursor-pointer list-none items-center gap-2.5 rounded-xl px-3 text-sm font-bold transition-colors [&::-webkit-details-marker]:hidden',
        'bg-indigo-50 text-indigo-800 hover:bg-indigo-100 dark:bg-indigo-400/15 dark:text-indigo-200 dark:hover:bg-indigo-400/25' => $admin,
        'bg-brand-50 text-brand-800 hover:bg-brand-100 dark:bg-brand-400/15 dark:text-brand-200 dark:hover:bg-brand-400/25' => ! $admin,
    ])>
        <flux:icon :name="$icon ?? ($admin ? 'shield-check' : 'user-round')" class="size-5" />
        {{ $label ?? ($admin ? 'เมนูผู้ดูแลระบบ' : 'เมนูผู้ใช้ทั่วไป') }}
        <flux:icon.chevron-down class="ms-auto size-4 group-open/section:rotate-180" />
    </summary>
    <div @class([
        'mt-1.5 flex flex-col gap-1 [&_[data-flux-sidebar-item]]:min-h-9 [&_[data-current]]:rounded-xl! [&_[data-current]]:border-transparent!',
        '[&_[data-current]]:bg-indigo-50! [&_[data-current]]:text-indigo-700! dark:[&_[data-current]]:bg-indigo-950! dark:[&_[data-current]]:text-indigo-200!' => $admin,
        '[&_[data-current]]:bg-brand-50! [&_[data-current]]:text-brand-700! dark:[&_[data-current]]:bg-brand-950! dark:[&_[data-current]]:text-brand-200!' => ! $admin,
    ])>
        {{ $slot }}
    </div>
</details>
