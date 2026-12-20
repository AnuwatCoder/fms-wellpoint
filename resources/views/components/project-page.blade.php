@props(['title','admin'=>false])
<x-layouts::app :title="$title">
    <div class="mx-auto grid w-full max-w-5xl min-w-0 gap-5 text-slate-900 lg:pb-0 dark:text-white">
        <header class="flex flex-wrap items-center justify-between gap-2">
            <div>
                <p class="text-sm font-semibold {{ $admin ? 'text-indigo-700 dark:text-indigo-300' : 'text-brand-700 dark:text-brand-300' }}">{{ $admin ? 'ผู้ดูแลระบบ' : 'FMS WellPoint' }}</p>
                <h1 class="health-title mt-1">{{ $title }}</h1>
            </div>
            {{ $actions ?? '' }}
            @unless($admin)
                <a href="{{ route('notices.index') }}" class="project-link shrink-0 rounded-full bg-white px-3 dark:bg-slate-900" aria-label="แจ้งเตือน"><flux:icon.bell class="size-5" /></a>
            @endunless
        </header>
        @if(!$admin && request()->routeIs('activities.*', 'challenges.*', 'rewards.*', 'notices.*'))
            @include('project.links')
        @endif
        @if(session('success'))
            <p role="status" class="rounded-2xl bg-brand-100 p-4 text-brand-900">{{ session('success') }}</p>
        @endif
        @if($errors->any())
            <ul role="alert" class="rounded-2xl bg-rose-50 p-4 text-rose-900">
                @foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach
            </ul>
        @endif
        {{ $slot }}
    </div>
</x-layouts::app>
