<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\SafetyReview\ReviewDesk;
use App\SafetyReview\ReviewPages;
use App\SafetyReview\ReviewRules;
use App\SafetyReview\SafetyReview;
use App\Scripts\ScriptCode;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/** The page of somebody from outside who judges how safe the program is. No account, and nothing about a centre or a patient. */
final class ReviewerController extends Controller
{
    public function __construct(private readonly ReviewDesk $desk) {}

    public function enter(Request $request, string $token): RedirectResponse
    {
        $this->desk->enter($request, $token);

        return to_route('reviewer');
    }

    public function show(Request $request): Response
    {
        $who = $this->desk->who($request);
        $response = Inertia::render('Reviewer', ['page' => $who === null ? null : app(ReviewPages::class)->outside($who)])->toResponse($request);
        $response->headers->set('Cache-Control', 'no-store, private');
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        $response->headers->set('Referrer-Policy', 'no-referrer');

        return $response;
    }

    public function open(Request $request): RedirectResponse
    {
        $said = $request->validate(['code' => ['required', 'string', 'max:30']], ['code.*' => 'Type the code that you got.']);
        $this->desk->open($request, ScriptCode::plain($said['code']));

        return to_route('reviewer');
    }

    public function free(Request $request): RedirectResponse
    {
        return $this->inside($request, function (SafetyReview $r) use ($request): RedirectResponse {
            $request->validate(['free' => ['accepted']], ['free.*' => 'Tick it, if it is true. If it is not, please close the page.']);
            $this->desk->free($r);

            return to_route('reviewer');
        }, false);
    }

    public function found(Request $request): RedirectResponse
    {
        return $this->inside($request, function (SafetyReview $r) use ($request): RedirectResponse {
            $this->desk->found([...self::point($request), 'kind' => $r->kind], $r);

            return to_route('reviewer')->with('message', $this->done('Written down', 'Nobody can change it or take it away. You see here what happens to it.'));
        });
    }

    public function judge(Request $request): RedirectResponse
    {
        return $this->inside($request, function (SafetyReview $r) use ($request): RedirectResponse {
            $said = $request->validate(['good' => ['required', 'boolean'], 'words' => ['required', 'string', 'min:3', 'max:2000'], 'key' => ['required', 'uuid']], ['good.*' => 'Choose one.', 'words.*' => 'Say what you have looked at.']);
            $this->desk->judge($this->named($request, 'reviewpoint'), $request->boolean('good'), trim($said['words']), $said['key'], $r);

            return to_route('reviewer')->with('message', $this->done('Written down', $request->boolean('good') ? 'This point is closed.' : 'It is open again.'));
        });
    }

    public function finish(Request $request): RedirectResponse
    {
        return $this->inside($request, function (SafetyReview $r) use ($request): RedirectResponse {
            $said = $request->validate(['words' => ['required', 'string', 'min:20', 'max:2000'], 'sure' => ['accepted']], ['words.*' => 'Say in a few sentences what you have looked at, what not, and what you think.', 'sure.*' => 'Tick it, if you are finished.']);
            $this->desk->finish($r, trim($said['words']));

            return to_route('reviewer')->with('message', $this->done('Thank you', 'The page stays open until its last day, so you can look at what was repaired.'));
        });
    }

    public function close(Request $request): RedirectResponse
    {
        $this->desk->close($request);

        return to_route('reviewer');
    }

    /** @return array{kind: 'care'|'security', area: string, weight: 'serious'|'middle'|'small', title: string, words: string, threat: ?int, key: string} */
    public static function point(Request $request): array
    {
        $rules = app(ReviewRules::class);
        /** @var array{kind?: 'care'|'security', area: string, weight: 'serious'|'middle'|'small', title: string, words: string, threat?: ?int, key: string} $said */
        $said = $request->validate([
            'kind' => ['sometimes', Rule::in(array_keys($rules->kinds))], 'area' => ['required', Rule::in(array_keys($rules->areas))], 'weight' => ['required', Rule::in(array_keys($rules->weights))],
            'title' => ['required', 'string', 'min:3', 'max:160'], 'words' => ['required', 'string', 'min:10', 'max:3000'], 'threat' => ['nullable', 'integer', 'min:1', 'max:100000'], 'key' => ['required', 'uuid'],
        ], ['kind.*' => 'Choose one.', 'area.*' => 'Choose what it is about.', 'weight.*' => 'Choose how bad it is.', 'title.*' => 'Write a short title.', 'words.*' => 'Say what can happen, and how you have seen it.', 'threat.*' => 'Type the number, or leave it empty.']);

        return ['kind' => $said['kind'] ?? 'care', 'area' => $said['area'], 'weight' => $said['weight'], 'title' => trim($said['title']), 'words' => trim($said['words']), 'threat' => ($said['threat'] ?? null) === null ? null : (int) $said['threat'], 'key' => $said['key']];
    }

    /** @param  callable(SafetyReview): RedirectResponse  $work */
    private function inside(Request $request, callable $work, bool $free = true): RedirectResponse
    {
        $r = $this->desk->who($request);

        return $r === null || ($free && $r->free_at === null) ? to_route('reviewer')->with('message', ['kind' => 'stopped', 'title' => 'The page is closed now', 'text' => 'Open the link again and type the code. If that does not help, ask the person who sent it.']) : $work($r);
    }
}
