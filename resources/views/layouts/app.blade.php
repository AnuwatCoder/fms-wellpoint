<x-layouts::app.sidebar :title="$title ?? null">
    <flux:main class="px-4 pb-[calc(5.5rem+env(safe-area-inset-bottom))] pt-2 sm:px-6 sm:pt-5 lg:px-9 lg:pb-10 lg:pt-8">
        {{ $slot }}
    </flux:main>
</x-layouts::app.sidebar>
