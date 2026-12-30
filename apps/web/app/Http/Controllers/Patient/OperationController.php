<?php

declare(strict_types=1);

namespace App\Http\Controllers\Patient;

use App\BeforeOperation\MyOperation;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Before an operation: hours, questions, and what will be done. For the website and for the app. */
final class OperationController extends Controller
{
    public function index(Request $request, MyOperation $mine): Response|JsonResponse
    {
        $page = $mine->page($this->account($request));

        return $request->is('api/*') ? response()->json($page) : Inertia::render('me/Operation', ['page' => $page]);
    }

    public function answers(Request $request): RedirectResponse|JsonResponse
    {
        $said = $request->validate([...self::RULES, 'answers' => ['present', 'array', 'max:40'], 'answers.*' => ['nullable', 'string', 'max:400']], ['answers.*' => 'At most 400 letters.']);

        return $this->say($request, 'answers', $said['answers'], 'The hospital can read it now', 'You can change an answer until the day.');
    }

    public function times(Request $request): RedirectResponse|JsonResponse
    {
        $said = $request->validate([...self::RULES, 'at' => ['required', 'integer']]);

        return $this->say($request, 'times', ['at' => (int) $said['at']], 'Good, you know the times', 'If the hospital changes them, you get a message.');
    }

    public function read(Request $request): RedirectResponse|JsonResponse
    {
        $said = $request->validate([...self::RULES, 'lang' => ['required', 'string', 'max:3']]);

        return $this->say($request, 'read', ['lang' => $said['lang']], 'Written down that you have read it', 'This is not a yes to the operation. You say yes or no after a doctor has talked with you.');
    }

    public function ask(Request $request): RedirectResponse|JsonResponse
    {
        $said = $request->validate([...self::RULES, 'words' => ['required', 'string', 'min:3', 'max:400']], ['words.*' => 'Write your question, 3 to 400 letters.']);

        return $this->say($request, 'ask', ['words' => $this->plain($said['words'])], 'Your question is there', 'The hospital reads it and answers here, or talks with you.');
    }

    public function no(Request $request): RedirectResponse|JsonResponse
    {
        $said = $request->validate([...self::RULES, 'words' => ['nullable', 'string', 'max:400']], ['words.*' => 'At most 400 letters.']);

        return $this->say($request, 'no', ['words' => $this->plain($said['words'] ?? '')], 'The hospital sees that you do not want it', 'Somebody will talk with you. Please call too if the day is near.');
    }

    public function again(Request $request): RedirectResponse|JsonResponse
    {
        $request->validate(self::RULES);

        return $this->say($request, 'again', [], 'You prepare for it again', 'This is not a yes yet. You say it after the talk with a doctor.');
    }

    private const array RULES = ['sheet' => ['required', 'uuid'], 'key' => ['required', 'uuid']];

    /**
     * @param  'answers'|'times'|'read'|'ask'|'no'|'again'  $kind
     * @param  array<string, mixed>  $body
     */
    private function say(Request $request, string $kind, array $body, string $title, string $text): RedirectResponse|JsonResponse
    {
        $mine = app(MyOperation::class);
        $mine->say($this->account($request), $this->named($request, 'link'), $this->named($request, 'operation'), $request->string('sheet')->toString(), $kind, $body, $request->string('key')->toString());

        return $request->is('api/*') ? response()->json($mine->page($this->account($request))) : to_route('me.operation')->with('message', $this->done($title, $text));
    }

    private function plain(string $words): string
    {
        return str($words)->squish()->toString();
    }
}
