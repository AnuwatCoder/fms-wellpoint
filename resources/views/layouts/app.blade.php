<x-layouts::app.sidebar :title="$title ?? null">
    <flux:main class="px-3 pb-28 pt-3 sm:px-6 sm:pt-5 lg:px-8 lg:pb-8 lg:pt-7">
        {{ $slot }}
    </flux:main>
</x-layouts::app.sidebar>
