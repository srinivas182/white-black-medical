<?php

declare(strict_types=1);

namespace App\Http\Controllers\Patient;

use App\Http\Controllers\Controller;
use App\Plain\MyResults;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as Sound;
use Inertia\Inertia;
use Inertia\Response;

/** Results in plain words, for the patient. Website and app. */
final class ResultsController extends Controller
{
    public function index(Request $request, MyResults $mine): Response|JsonResponse
    {
        $page = $mine->page($this->account($request));

        return $request->is('api/*') ? $this->json(['mine' => $page]) : Inertia::render('me/Results', ['mine' => $page]);
    }

    public function show(Request $request, MyResults $mine): Response|JsonResponse
    {
        $page = $mine->one($this->account($request), $this->named($request, 'link'), $this->named($request, 'work'));

        return $request->is('api/*') ? $this->json(['page' => $page]) : Inertia::render('me/Result', ['page' => $page]);
    }

    /** What the doctor says about an X-ray or a scan. */
    public function picture(Request $request, MyResults $mine): Response|JsonResponse
    {
        $page = $mine->picture($this->account($request), $this->named($request, 'link'), $this->named($request, 'image'));

        return $request->is('api/*') ? $this->json(['page' => $page]) : Inertia::render('me/Picture', ['page' => $page]);
    }

    public function ask(Request $request, MyResults $mine): RedirectResponse|JsonResponse
    {
        $said = $request->validate(['words' => ['required', 'string', 'min:2', 'max:500'], 'key' => ['required', 'uuid']], ['words.*' => 'Write your question, at most 500 letters.']);
        $mine->ask($this->account($request), $this->named($request, 'link'), $this->named($request, 'work'), trim($said['words']), $said['key']);

        return $this->after($request, $mine, $this->done('Your question is sent', 'The doctor who looked at your result reads it.'));
    }

    public function clear(Request $request, MyResults $mine): RedirectResponse|JsonResponse
    {
        $mine->clear($this->account($request), $this->named($request, 'link'), $this->named($request, 'work'));

        return $this->after($request, $mine, $this->done('Good', 'Your doctor sees that it is clear to you.'));
    }

    public function voice(Request $request, MyResults $mine): Sound
    {
        $voice = $mine->voice($this->account($request), $this->named($request, 'link'), $this->named($request, 'work'));

        return response($voice['sound'], 200, ['Content-Type' => $voice['kind'], 'Content-Length' => (string) strlen($voice['sound']), 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    /** @param  array{kind: string, title: string, text: string}  $message */
    private function after(Request $request, MyResults $mine, array $message): RedirectResponse|JsonResponse
    {
        [$link, $work] = [$this->named($request, 'link'), $this->named($request, 'work')];

        return $request->is('api/*') ? $this->json(['page' => $mine->one($this->account($request), $link, $work)]) : to_route('me.result', [$link, $work])->with('message', $message);
    }

    /** @param  array<string, mixed>  $data */
    private function json(array $data): JsonResponse
    {
        return response()->json($data)->header('Cache-Control', 'no-store, private');
    }
}
