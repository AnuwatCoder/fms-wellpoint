@canany(['activities.view','challenges.view','rewards.view'])
    @php($home = request()->routeIs('dashboard'))
    <nav @class(['health-card grid grid-cols-3 items-center gap-1 px-2! py-3! md:col-span-2' => $home, 'health-segments text-xs sm:text-sm' => ! $home]) aria-label="กิจกรรมและรางวัล">
        @foreach ([
            'activities' => ['activity', 'กิจกรรม', 'bg-brand-50 text-brand-700 dark:bg-brand-950 dark:text-brand-300'],
            'challenges' => ['flag', 'ภารกิจและเหรียญ', 'bg-sky-50 text-sky-600 dark:bg-sky-950 dark:text-sky-300'],
            'rewards' => ['gift', 'แลกรางวัล', 'bg-amber-50 text-amber-600 dark:bg-amber-950 dark:text-amber-300'],
        ] as $key => [$icon, $label, $colors])
            @can($key.'.view')
                <a href="{{ route($key.'.index') }}" @if (request()->routeIs($key.'.*')) aria-current="page" @endif
                    @class(['group flex flex-col items-center justify-center gap-2 text-center text-xs font-semibold hover:text-brand-700 sm:text-sm dark:hover:text-brand-300' => $home])>
                    @if ($home)
                        <span class="grid size-11 place-items-center rounded-full transition group-hover:scale-105 sm:size-12 {{ $colors }}"><flux:icon :name="$icon" class="size-6" /></span>
                    @endif
                    {{ $label }}
                </a>
            @endcan
        @endforeach
    </nav>
@endcanany
