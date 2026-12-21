@use('App\Support\Asset')

<meta charset="utf-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0" />
<meta name="csrf-token" content="{{ csrf_token() }}" />
@auth
    <meta name="wellpoint-owner" content="{{ auth()->user()->offlineKey() }}">
@endauth
<script src="/offline-store.js" defer></script>
<meta name="theme-color" content="#0f766e" />
<meta name="mobile-web-app-capable" content="yes" />
<meta name="apple-mobile-web-app-capable" content="yes" />
<meta name="apple-mobile-web-app-status-bar-style" content="black-translucent" />

<title>
    {{ filled($title ?? null) ? $title.' - '.config('app.name', 'Laravel') : config('app.name', 'Laravel') }}
</title>

<link rel="icon" href="/favicon.svg" type="image/svg+xml">
<link rel="icon" href="/favicon.ico" sizes="16x16 32x32 48x48">
<link rel="apple-touch-icon" href="/apple-touch-icon.png" sizes="180x180">
<link rel="manifest" href="/manifest.webmanifest">

<link rel="preload" href="/fonts/anuphan/thai.woff2" as="font" type="font/woff2" crossorigin>
<link rel="preload" href="/fonts/anuphan/latin.woff2" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="/fonts/anuphan/anuphan.css">

<link rel="stylesheet" href="{{ Asset::url('resources/css/app.css') }}">
<script type="module" src="{{ Asset::url('resources/js/app.js') }}"></script>
@fluxAppearance
