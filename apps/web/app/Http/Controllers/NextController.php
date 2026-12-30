<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\AfterHome\NextDoctor;
use App\Scripts\ScriptCode;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/** The page of the next doctor. See App\AfterHome\NextDoctor. */
final class NextController extends Controller
{
    /** The link leaves the address at once, so it does not stay in a list of visited pages. */
    public function enter(Request $request, NextDoctor $door, string $token): RedirectResponse
    {
        $door->enter($request, $token);

        return to_route('next');
    }

    public function show(Request $request, NextDoctor $door): Response
    {
        $answer = Inertia::render('NextDoctor', ['open' => $door->page($request)])->toResponse($request);
        $answer->headers->set('X-Robots-Tag', 'noindex');
        $answer->headers->set('Referrer-Policy', 'no-referrer');
        $answer->headers->set('Cache-Control', 'no-store, private');

        return $answer;
    }

    public function open(Request $request, NextDoctor $door): RedirectResponse
    {
        $said = $request->validate(['code' => ['required', 'string', 'max:30']], ['code.*' => 'Type the code that you got by phone.']);
        $door->open($request, ScriptCode::plain($said['code']));

        return to_route('next');
    }

    public function took(Request $request, NextDoctor $door): RedirectResponse
    {
        $said = $request->validate(['by' => ['required', 'string', 'min:2', 'max:100'], 'key' => ['required', 'uuid']], ['by.*' => 'Write your name.']);
        $door->took($request, str($said['by'])->squish()->toString(), $said['key']);

        return to_route('next')->with('message', $this->done('Thank you', 'The hospital sees that you have it.'));
    }

    public function ask(Request $request, NextDoctor $door): RedirectResponse
    {
        $said = $request->validate(['words' => ['required', 'string', 'min:3', 'max:500'], 'key' => ['required', 'uuid']], ['words.*' => 'Write your question.']);
        $door->ask($request, str($said['words'])->squish()->toString(), $said['key']);

        return to_route('next')->with('message', $this->done('Your question is at the hospital', 'The answer stands here when you look again. Is it urgent? Then call.'));
    }

    public function close(Request $request): RedirectResponse
    {
        $request->session()->forget(['next', 'next_at']);

        return to_route('next');
    }
}
