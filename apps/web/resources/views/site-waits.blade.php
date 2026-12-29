<!DOCTYPE html>
<html lang="en">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="robots" content="noindex">
        <title>Not at the moment</title>
        <link rel="icon" href="/favicon.svg" type="image/svg+xml">
        @vite(['resources/css/app.css', 'resources/js/still.ts'])
    </head>
    <body class="bg-white">
        <main class="mx-auto max-w-2xl p-5 text-lg" data-area="support">
            <section class="hero rounded-3xl p-6">
                <h1 class="text-3xl">We are not here at the moment</h1>
                <p class="mt-2">Go on with paper, and try again in a minute. Is somebody in danger? Do not wait for this page. Act, and call for help.</p>
                <p class="mt-4"><a class="inline-flex min-h-12 items-center rounded-xl border-2 border-k bg-white px-5 font-semibold text-k-ink" href="{{ url('/') }}">Try again</a></p>
            </section>
            <details class="mt-5 rounded-3xl border-[1.5px] border-line p-5">
                <summary class="min-h-11 cursor-pointer font-head text-xl font-bold">For the person on call</summary>
                <ol class="mt-3 grid list-decimal gap-4 pl-6">
                    @foreach ($steps as $step)
                        <li><b>{{ $step['title'] }}</b><br>{{ $step['text'] }}@isset($step['command'])<code class="mt-2 block rounded-xl bg-k-tint p-3 text-base break-words">{{ $step['command'] }}</code>@endisset</li>
                    @endforeach
                </ol>
            </details>
        </main>
    </body>
</html>
