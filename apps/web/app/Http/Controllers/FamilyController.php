<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Wards\NewsDoor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/** News for somebody of the family. Nobody is signed in: link and code open it. */
final class FamilyController extends Controller
{
    /** The link leaves the address at once, so it does not stay in a list of visited pages. */
    public function enter(Request $request, string $token): RedirectResponse
    {
        app(NewsDoor::class)->enter($request, $token);

        return to_route('family');
    }

    public function show(Request $request): Response
    {
        $answer = Inertia::render('Family', ['open' => app(NewsDoor::class)->page($request)])->toResponse($request);
        $answer->headers->set('X-Robots-Tag', 'noindex');
        $answer->headers->set('Referrer-Policy', 'no-referrer');
        $answer->headers->set('Cache-Control', 'no-store, private');

        return $answer;
    }

    public function open(Request $request): RedirectResponse
    {
        app(NewsDoor::class)->open($request, (string) $request->validate(['code' => ['required', 'string', 'max:20']], ['code.*' => 'Type the six numbers of your code.'])['code']);

        return to_route('family');
    }

    public function close(Request $request): RedirectResponse
    {
        app(NewsDoor::class)->leave($request);

        return to_route('family');
    }
}
