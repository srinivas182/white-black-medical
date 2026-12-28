<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Scripts\ScriptCode;
use App\TestWords\ReaderDesk;
use App\TestWords\WordReader;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/** The page of a doctor or a native speaker who reads our texts. No account and nothing about a patient. */
final class ReaderController extends Controller
{
    public function enter(Request $request, string $token): RedirectResponse
    {
        app(ReaderDesk::class)->enter($request, $token);

        return to_route('reader');
    }

    public function show(Request $request): Response
    {
        $desk = app(ReaderDesk::class);
        $who = $desk->who($request);
        $response = Inertia::render('Reader', ['page' => $who === null ? null : $desk->page($who)])->toResponse($request);
        $response->headers->set('Cache-Control', 'no-store, private');
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        $response->headers->set('Referrer-Policy', 'no-referrer');

        return $response;
    }

    public function open(Request $request): RedirectResponse
    {
        $said = $request->validate(['code' => ['required', 'string', 'max:30']], ['code.*' => 'Type the code that you got.']);
        app(ReaderDesk::class)->open($request, ScriptCode::plain($said['code']));

        return to_route('reader');
    }

    public function yes(Request $request): RedirectResponse
    {
        $who = $this->who($request);

        if ($who === null) {
            return $this->closed();
        }

        $said = $request->validate(['key' => ['required', 'string', 'max:40'], 'mark' => ['required', 'string', 'size:16'], 'about' => ['nullable', 'required_with:why', 'string', 'max:1000'], 'why' => ['nullable', 'required_with:about', 'string', 'max:1000']], ['about.*' => 'Write what the test looks at.', 'why.*' => 'Write what it is for.']);
        app(ReaderDesk::class)->yes($who, $said['key'], $said['mark'], $said['about'] ?? null, $said['why'] ?? null);

        return to_route('reader')->with('message', $this->done('Signed', 'With your name, your number and the time.'));
    }

    public function no(Request $request): RedirectResponse
    {
        $who = $this->who($request);

        if ($who === null) {
            return $this->closed();
        }

        $said = $request->validate(['key' => ['required', 'string', 'max:40'], 'mark' => ['required', 'string', 'size:16'], 'words' => ['required', 'string', 'min:3', 'max:400']], ['words.*' => 'Say what is wrong, in a few words.']);
        app(ReaderDesk::class)->no($who, $said['key'], $said['mark'], str($said['words'])->squish()->toString());

        return to_route('reader')->with('message', $this->done('Written down', 'No patient sees these words. We write them again.'));
    }

    /** A native speaker. */
    public function word(Request $request): RedirectResponse
    {
        $who = $this->who($request);

        if ($who === null) {
            return $this->closed();
        }

        $said = $request->validate(['id' => ['required', 'string', 'max:20'], 'version' => ['required', 'integer', 'min:0'], 'text' => ['nullable', 'string', 'max:2000']], ['text.*' => 'Write the text first.']);
        app(ReaderDesk::class)->read($who, $said['id'], (int) $said['version'], $said['text'] ?? null);

        return to_route('reader')->with('message', $this->done('Thank you', 'Your yes is written down.'));
    }

    public function close(Request $request): RedirectResponse
    {
        app(ReaderDesk::class)->close($request);

        return to_route('reader');
    }

    private function who(Request $request): ?WordReader
    {
        return app(ReaderDesk::class)->who($request);
    }

    private function closed(): RedirectResponse
    {
        return to_route('reader')->with('message', ['kind' => 'stopped', 'title' => 'The page is closed now', 'text' => 'Open the link again and type the code. If that does not help, ask the person who sent it.']);
    }
}
