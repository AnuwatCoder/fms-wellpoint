@props(['steps', 'goal', 'goalDays', 'recordedDays'])
@php
    $rings = [
        [85, min(1, $steps / max($goal, 1)), '#0f766e', '#2dd4bf'],
        [63, $goalDays / 7, '#f59e0b', '#fde047'],
        [41, $recordedDays / 30, '#0284c7', '#38bdf8'],
    ];
@endphp
<div {{ $attributes->class('activity-rings') }}>
    <svg viewBox="0 0 194 194" fill="none" aria-hidden="true" class="w-full max-w-56 justify-self-center">
        @foreach ($rings as $index => [$radius, $fraction, $start, $end])
            @php
                $angle = 2 * M_PI * $fraction;
                $x = 97 + $radius * sin($angle);
                $y = 97 - $radius * cos($angle);
            @endphp
            <defs>
                <linearGradient id="wellpoint-ring-{{ $index }}" x1="0" y1="0" x2="1" y2="1">
                    <stop stop-color="{{ $start }}" />
                    <stop offset="1" stop-color="{{ $end }}" />
                </linearGradient>
            </defs>
            <g stroke-width="19">
                <circle cx="97" cy="97" r="{{ $radius }}" stroke="{{ $start }}" stroke-opacity=".14" />
                @if ($fraction > 0)
                    <circle cx="97" cy="97" r="{{ $radius }}" transform="rotate(-90 97 97)" pathLength="100"
                        stroke="url(#wellpoint-ring-{{ $index }})" stroke-linecap="round"
                        stroke-dasharray="{{ round(100 * $fraction, 3) }} 100" />
                    @if ($fraction > .93)
                        <circle cx="{{ $x }}" cy="{{ $y }}" r="9.5" fill="{{ $end }}" style="filter:drop-shadow(1px 2px 2px rgb(0 0 0 / 18%))" />
                    @endif
                @endif
            </g>
            @if ($fraction > .08)
                <path d="M-6 0H5 M1 -4L5 0L1 4" transform="translate(97 {{ 97 - $radius }})" stroke="{{ $index === 1 ? '#78350f' : '#083344' }}" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round" />
            @endif
        @endforeach
        <g transform="translate(79 79) scale(1.5)" class="text-brand-600 dark:text-brand-300">
            <path fill="currentColor" d="M12 21C10 19 2 14 2 8a5.5 5.5 0 0 1 10-3 5.5 5.5 0 0 1 10 3c0 6-8 11-10 13Z"/>
            <path d="M2 11h5l2-4 3 8 2-5 1 1h7" stroke-width="1.6" stroke-linejoin="round" class="stroke-white dark:stroke-slate-900"/>
        </g>
    </svg>
    <dl class="grid min-w-0 gap-2.5 leading-tight tabular-nums sm:gap-3">
        <div>
            <dt class="text-brand-700 dark:text-brand-300">ก้าววันนี้</dt>
            <dd>{{ number_format($steps) }} <span>/ {{ number_format($goal) }}</span></dd>
        </div>
        <div>
            <dt class="text-amber-700 dark:text-amber-400">วันที่ถึงเป้า</dt>
            <dd>{{ $goalDays }} <span>/ 7 วัน</span></dd>
        </div>
        <div>
            <dt class="text-sky-700 dark:text-sky-400">วันที่มีข้อมูล</dt>
            <dd>{{ $recordedDays }} <span>/ 30 วัน</span></dd>
        </div>
    </dl>
</div>
