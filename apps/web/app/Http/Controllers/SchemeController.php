<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Proof\SchemeDoor;
use App\Scripts\ScriptCode;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/** The page for one person at a medical aid. Nobody is signed in: link and code open the papers of one claim. Look only. */
final class SchemeController extends Controller
{
    /** The link leaves the address at once, so it does not stay in a list of visited pages. */
    public function enter(Request $request, string $token): RedirectResponse
    {
        app(SchemeDoor::class)->enter($request, $token);

        return to_route('scheme');
    }

    public function show(Request $request): Response
    {
        return $this->quiet($request, 'Scheme', ['open' => app(SchemeDoor::class)->page($request)]);
    }

    public function open(Request $request): RedirectResponse
    {
        $said = $request->validate(['code' => ['required', 'string', 'max:30']], ['code.*' => 'Type the code that you got by phone.']);
        app(SchemeDoor::class)->open($request, ScriptCode::plain($said['code']));

        return to_route('scheme');
    }

    public function paper(Request $request): Response
    {
        $paper = app(SchemeDoor::class)->paper($request, $this->named($request, 'proof'));

        return $paper === null ? to_route('scheme') : $this->quiet($request, 'ProofPaper', ['paper' => $paper, 'back' => '/scheme', 'outside' => true]);
    }

    public function letter(Request $request): Response
    {
        $letter = app(SchemeDoor::class)->letter($request);

        return $letter === null ? to_route('scheme') : $this->quiet($request, 'AppealLetter', ['letter' => array_diff_key($letter, ['id' => 0, 'claimId' => 0, 'seen' => 0]), 'sign' => false, 'back' => '/scheme', 'outside' => true]);
    }

    public function ask(Request $request): RedirectResponse
    {
        $said = $request->validate(['words' => ['required', 'string', 'min:3', 'max:500'], 'key' => ['required', 'uuid']], ['words.*' => 'Write your question.']);
        app(SchemeDoor::class)->ask($request, trim($said['words']), $said['key']);

        return to_route('scheme')->with('message', $this->done('Your question is at the centre', 'The answer stands here when you look again.'));
    }

    public function close(Request $request): RedirectResponse
    {
        $request->session()->forget(['scheme', 'scheme_at']);

        return to_route('scheme');
    }

    /** @param  array<string, mixed>  $data */
    private function quiet(Request $request, string $page, array $data): Response
    {
        $answer = Inertia::render($page, $data)->toResponse($request);
        $answer->headers->set('X-Robots-Tag', 'noindex');
        $answer->headers->set('Referrer-Policy', 'no-referrer');
        $answer->headers->set('Cache-Control', 'no-store, private');

        return $answer;
    }
}
