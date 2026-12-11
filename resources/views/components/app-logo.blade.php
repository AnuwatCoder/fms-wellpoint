@props([
    'sidebar' => false,
])

@if($sidebar)
    <flux:sidebar.brand :name="config('app.name', 'Laravel')" {{ $attributes }}>
        <x-slot name="logo" class="flex aspect-square size-9 items-center justify-center rounded-xl bg-brand-600 text-white shadow-sm shadow-brand-900/20 dark:bg-brand-500 dark:text-slate-950">
            <x-app-logo-icon class="size-6" />
        </x-slot>
    </flux:sidebar.brand>
@else
    <flux:brand :name="config('app.name', 'Laravel')" {{ $attributes }}>
        <x-slot name="logo" class="flex aspect-square size-9 items-center justify-center rounded-xl bg-brand-600 text-white shadow-sm shadow-brand-900/20 dark:bg-brand-500 dark:text-slate-950">
            <x-app-logo-icon class="size-6" />
        </x-slot>
    </flux:brand>
@endif
