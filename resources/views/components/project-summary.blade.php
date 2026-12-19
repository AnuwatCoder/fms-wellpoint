@props(['cards', 'label'])

<nav class="grid min-w-0 grid-cols-3 gap-2 sm:gap-4" aria-label="{{ $label }}">
    @foreach ($cards as [$title, $count, $icon, $url, $color])
        <a href="{{ $url }}" class="health-card group flex flex-col items-center gap-1 p-2! transition hover:ring-2 hover:ring-brand-500 sm:flex-row sm:gap-3 sm:p-4!">
            <span class="grid size-9 shrink-0 place-items-center rounded-xl sm:size-12 {{ $color }}">
                <flux:icon :name="$icon" class="size-5 sm:size-6" />
            </span>
            <div class="text-center sm:text-left">
                <div class="text-xs font-medium text-slate-600 sm:text-sm dark:text-slate-300">{{ $title }}</div>
                <div class="text-2xl font-bold tabular-nums">{{ number_format($count) }}</div>
            </div>
            <flux:icon.chevron-right class="ml-auto hidden size-4 text-slate-400 group-hover:text-brand-600 sm:block" />
        </a>
    @endforeach
</nav>
