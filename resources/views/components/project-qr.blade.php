@props(['code','label'])
<details x-data @toggle="if ($el.open) $el.scrollIntoView({ block: 'center' })">
    <summary class="project-link"><flux:icon.qr-code class="size-5" />{{ $label }}</summary>
    <img class="mx-auto w-full max-w-52 rounded-2xl" width="256" height="256" src="{{ \App\Services\ProjectQr::image($code) }}" alt="{{ $label }}">
    <code class="mt-3 block text-center text-xs break-all select-all">{{ $code }}</code>
</details>
