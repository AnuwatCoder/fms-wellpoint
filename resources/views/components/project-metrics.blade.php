@props(['items'])
<dl class="grid grid-cols-2 gap-3 sm:grid-cols-3">
    @foreach($items as $label => $value)
        <div class="health-card min-w-0 p-4!">
            <dt class="text-sm text-slate-600 dark:text-slate-300">{{ $label }}</dt>
            <dd class="mt-2 text-xl font-bold tabular-nums text-brand-800 sm:text-2xl dark:text-brand-300">{{ is_int($value) ? number_format($value) : $value }}</dd>
        </div>
    @endforeach
</dl>
