<!DOCTYPE html>
<html lang="en">
    {{-- Only programs read this, to draw the small picture of a link in a chat. People go straight to the website. --}}
    <head>
        <meta charset="utf-8">
        <meta name="robots" content="noindex">
        <title>{{ $title }}</title>
        <meta name="description" content="{{ $text }}">
        <meta property="og:type" content="website">
        <meta property="og:site_name" content="Black and White Medicals">
        <meta property="og:title" content="{{ $title }}">
        <meta property="og:description" content="{{ $text }}">
        <meta property="og:image" content="{{ $picture }}">
        <meta property="og:image:width" content="1200">
        <meta property="og:image:height" content="630">
        <meta name="twitter:card" content="summary_large_image">
    </head>
    <body><p>{{ $title }}</p><p>{{ $text }}</p><p><a href="{{ $to }}">Black and White Medicals</a></p></body>
</html>
