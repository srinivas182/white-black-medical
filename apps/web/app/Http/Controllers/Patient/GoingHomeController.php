<?php

declare(strict_types=1);

namespace App\Http\Controllers\Patient;

use App\AfterHome\MyAfterHome;
use App\GoingHome\HomeRules;
use App\GoingHome\MyGoingHome;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** The page for going home. For the website and for the app. */
final class GoingHomeController extends Controller
{
    public function index(Request $request, MyGoingHome $mine): Response|JsonResponse
    {
        $page = $mine->page($this->account($request));

        return $request->is('api/*') ? response()->json($page) : Inertia::render('me/GoingHome', ['page' => $page]);
    }

    public function said(Request $request, HomeRules $rules): RedirectResponse|JsonResponse
    {
        $said = $request->validate([...self::KEY, 'topic' => ['required', Rule::in(array_keys($rules->topics))], 'words' => ['required', 'string', 'min:3', 'max:600']], ['words.*' => 'Say it in your own words, 3 to 600 letters.']);

        return $this->say($request, 'said', ['topic' => $said['topic'], 'words' => $this->plain($said['words'])], 'Thank you', 'Somebody of the hospital reads it and talks with you about it.');
    }

    public function read(Request $request): RedirectResponse|JsonResponse
    {
        $said = $request->validate([...self::KEY, 'lang' => ['required', 'string', 'max:3']]);

        return $this->say($request, 'read', ['lang' => $said['lang']], 'Written down that you have read it', 'The page stays here. Look at it as often as you like.');
    }

    public function ask(Request $request): RedirectResponse|JsonResponse
    {
        $said = $request->validate([...self::KEY, 'words' => ['required', 'string', 'min:3', 'max:400']], ['words.*' => 'Write your question, 3 to 400 letters.']);

        return $this->say($request, 'ask', ['words' => $this->plain($said['words'])], 'Your question is there', 'The hospital answers here. Do you feel worse? Then do not wait, call.');
    }

    /** How are you, some days after going home. */
    public function after(Request $request, MyAfterHome $mine): RedirectResponse|JsonResponse
    {
        $said = $request->validate([...self::KEY, 'rule' => ['required', 'uuid'], 'answers' => ['present', 'array'], 'answers.*' => ['nullable', 'in:yes,no,unknown'], 'words' => ['nullable', 'string', 'max:600']], ['answers.*' => 'Please answer every question.', 'words.*' => 'Use at most 600 letters.']);
        $look = $mine->said($this->account($request), $this->named($request, 'link'), $this->named($request, 'homepaper'), $said['rule'], $said['answers'], $this->plain($said['words'] ?? ''), $said['key']);

        // No friendly flower above "please call now": the page itself says it, on top and in red.
        return $look && ! $request->is('api/*') ? to_route('me.gohome') : $this->back($request, 'Thank you', 'Somebody of the hospital reads it. Do you feel worse later? Then call.');
    }

    /** Yes, no, or not any more: may this doctor read the report? */
    public function doctor(Request $request, MyAfterHome $mine): RedirectResponse|JsonResponse
    {
        $answer = $this->named($request, 'answer');
        [$account, $link, $paper, $door] = [$this->account($request), $this->named($request, 'link'), $this->named($request, 'homepaper'), $this->named($request, 'nextdoor')];
        $answer === 'stop' ? $mine->stop($account, $link, $paper, $door) : $mine->answer($account, $link, $paper, $door, $answer === 'yes');

        return $this->back($request, ...match ($answer) {
            'yes' => ['You said yes', 'The hospital sends the report to this doctor. You can stop it at any time.'],
            'no' => ['You said no', 'Nothing goes out. Your care stays the same.'],
            default => ['Stopped', 'This doctor cannot open the report any more.'],
        });
    }

    private function back(Request $request, string $title, string $text): RedirectResponse|JsonResponse
    {
        return $request->is('api/*') ? response()->json(app(MyGoingHome::class)->page($this->account($request))) : to_route('me.gohome')->with('message', $this->done($title, $text));
    }

    private const array KEY = ['key' => ['required', 'uuid']];

    /**
     * @param  'said'|'read'|'ask'  $kind
     * @param  array<string, mixed>  $body
     */
    private function say(Request $request, string $kind, array $body, string $title, string $text): RedirectResponse|JsonResponse
    {
        $mine = app(MyGoingHome::class);
        $mine->say($this->account($request), $this->named($request, 'link'), $this->named($request, 'homepaper'), $kind, $body, $request->string('key')->toString());

        return $request->is('api/*') ? response()->json($mine->page($this->account($request))) : to_route('me.gohome')->with('message', $this->done($title, $text));
    }

    private function plain(string $words): string
    {
        return str($words)->squish()->toString();
    }
}
