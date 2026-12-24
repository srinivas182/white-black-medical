<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Centres\Centre;
use App\Packages\Modules;
use App\Queue\QueueReport;
use App\Queue\Screen;
use App\Queue\Screens;
use App\Tenancy\CentreContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/** The television in the waiting room. Nobody is signed in there, so it gets numbers and rooms, never a name of a patient. */
final class ScreenController extends Controller
{
    private const string COOKIE = 'waiting_screen';

    public function show(Request $request, Screens $screens): Response
    {
        $word = $this->word($request);
        $new = $screens->known($word) === null;
        $word = $new || $word === null ? Str::random(48) : $word;
        $data = $new ? null : $this->data($screens->known($word));
        $answer = Inertia::render('Screen', ['data' => $data, 'code' => $data === null ? $screens->code($word) : null])->toResponse($request);
        $answer->headers->set('X-Robots-Tag', 'noindex');
        // A television is off at night. The word lives for a year, a sign-in would not.
        $answer->headers->setCookie(Cookie::make(self::COOKIE, $word, 60 * 24 * 365, secure: $request->secure(), httpOnly: true, sameSite: 'lax'));

        return $answer;
    }

    public function state(Request $request, Screens $screens): JsonResponse
    {
        return response()->json(['data' => $this->data($screens->known($this->word($request)))]);
    }

    /** @return ?array<string, mixed> Null: not connected, or taken off by the centre. */
    private function data(?Screen $screen): ?array
    {
        $centre = $screen?->for_centre_id === null ? null : Centre::query()->where(['status' => 'active', 'cell' => config()->string('platform.cell')])->find($screen->for_centre_id);

        if ($screen === null || $centre === null) {
            return null;
        }

        $screen->seen_at?->gt(now()->subMinute()) || $screen->update(['seen_at' => now()]);

        return app(CentreContext::class)->run($centre->id, fn (): ?array => app(Modules::class)->open('queue') ? app(QueueReport::class)->screen($centre) : null);
    }

    private function word(Request $request): ?string
    {
        $word = $request->cookie(self::COOKIE);

        return is_string($word) ? $word : null;
    }
}
