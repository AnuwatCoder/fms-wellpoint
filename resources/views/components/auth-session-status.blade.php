@props([
    'status',
    'variant' => 'success',
])

@if ($status)
    <div {{ $attributes->class([
        'rounded-xl px-3 py-2 text-sm font-medium',
        'bg-green-50 text-green-700 dark:bg-green-950/50 dark:text-green-300' => $variant === 'success',
        'bg-amber-50 text-amber-800 dark:bg-amber-950/50 dark:text-amber-200' => $variant === 'warning',
        'bg-red-50 text-red-700 dark:bg-red-950/50 dark:text-red-300' => $variant === 'error',
    ]) }}>
        {{ $status }}
    </div>
@endif
