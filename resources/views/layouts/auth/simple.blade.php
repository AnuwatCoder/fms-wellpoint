<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-slate-50 antialiased dark:bg-linear-to-b dark:from-slate-950 dark:to-brand-950">
        <div class="flex min-h-svh flex-col items-center justify-center gap-6 p-5 md:p-10">
            <div class="flex w-full max-w-sm flex-col gap-2">
                <a href="{{ route('home') }}" class="flex flex-col items-center gap-2 font-medium" wire:navigate>
                    <span class="mb-1 flex size-14 items-center justify-center rounded-2xl bg-brand-600 text-white shadow-lg shadow-brand-900/20 dark:bg-brand-500 dark:text-slate-950">
                        <x-app-logo-icon class="size-8" />
                    </span>
                    <span class="text-lg font-bold text-slate-900 dark:text-white">{{ config('app.name', 'Laravel') }}</span>
                    <span class="text-sm font-normal text-slate-500 dark:text-slate-400">Smart Health Bank</span>
                </a>
                <div class="mt-4 flex flex-col gap-6 rounded-3xl border border-slate-200 bg-white p-6 shadow-xl shadow-slate-900/5 dark:border-slate-800 dark:bg-slate-900">
                    {{ $slot }}
                </div>
            </div>
        </div>

        @persist('toast')
            <flux:toast.group>
                <flux:toast />
            </flux:toast.group>
        @endpersist

        @fluxScripts
    </body>
</html>
