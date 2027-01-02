@php($card ??= \App\Website\PageCards::plain())
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
        {{-- Only public pages of the live system say index, and only after somebody has switched it on. See App\Website\PageCards --}}
        <meta name="robots" content="{{ $card['index'] ? 'index, follow, max-image-preview:large' : 'noindex' }}">
        <meta name="theme-color" content="#16203a">
        <link rel="icon" href="/favicon.svg" type="image/svg+xml">
        <link rel="icon" href="/icon-32.png" sizes="32x32" type="image/png">
        <link rel="apple-touch-icon" href="/apple-touch-icon.png">
        <meta property="og:type" content="{{ $card['kind'] ?? 'website' }}">
        <meta property="og:site_name" content="Black and White Medicals">
        <meta property="og:title" content="{{ $card['head'] }}">
        <meta property="og:description" content="{{ $card['text'] }}">
        <meta property="og:image" content="{{ $card['picture'] }}">
        <meta property="og:locale" content="en_ZA">
        <meta name="twitter:card" content="summary_large_image">
        @isset($card['address'])
        <link rel="canonical" href="{{ $card['address'] }}">
        <meta property="og:url" content="{{ $card['address'] }}">
        @foreach ($card['data'] as $data)
        <script type="application/ld+json">{!! json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) !!}</script>
        @endforeach
        @endisset
        @vite(['resources/css/app.css', 'resources/js/app.tsx'])
        <x-inertia::head>
            <title data-inertia>{{ $card['title'] }}</title>
            <meta data-inertia="about" name="description" content="{{ $card['about'] }}">
        </x-inertia::head>
    </head>
    <body>
        <x-inertia::app />
        @isset($card['words'])
        {{-- The same words as the page, for readers that run no script. --}}
        <noscript>
            <h1>{{ $card['words'][0]['head'] ?? $card['head'] }}</h1>
            <p>{{ $card['about'] }}</p>
            @foreach ($card['words'] as $part)
            @if (! $loop->first)
            <h2>{{ $part['head'] }}</h2>
            @endif
            @foreach ($part['lines'] as $line)
            <p>{{ $line }}</p>
            @endforeach
            @endforeach
            <ul>
            @foreach ($card['links'] as $path => $name)
                <li><a href="{{ url($path) }}">{{ $name }}</a></li>
            @endforeach
            </ul>
        </noscript>
        @endisset
    </body>
</html>
