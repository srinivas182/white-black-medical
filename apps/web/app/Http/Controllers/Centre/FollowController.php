<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Access\Ability;
use App\FollowUps\FollowDesk;
use App\FollowUps\FollowReport;
use App\FollowUps\ResultHands;
use App\Patients\Patient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Things to do for patients, with a person and a day. Website, and the care app with the same addresses. */
final class FollowController extends CentreController
{
    public function index(Request $request, FollowReport $report): Response|JsonResponse
    {
        $this->here($request);
        $page = $report->page($this->centre($request), $this->me($request));

        return $request->expectsJson() ? response()->json(['page' => $page]) : Inertia::render('centre/FollowUps', [...$this->frame($request), 'page' => $page]);
    }

    public function store(Request $request, FollowDesk $desk): RedirectResponse|JsonResponse
    {
        $this->here($request);
        $said = $request->validate(['title' => ['required', 'string', 'min:3', 'max:200'], 'who' => ['required', 'uuid'], 'due' => ['required', 'date_format:Y-m-d'], 'key' => ['required', 'uuid']], ['title.*' => 'Write what has to be done, at most 200 letters.', 'who.*' => 'Choose who does it.', 'due.*' => 'Choose a day.']);
        $made = $desk->give(Patient::query()->findOrFail($this->named($request, 'patient')), $this->plain($said['title']), $said['who'], $said['due'], $said['key'], $this->centre($request), $this->me($request));

        return $request->expectsJson() ? response()->json(['follow' => ['id' => $made->id]], 201) : back()->with('message', $this->done('Written down', 'It stands on the list until somebody has done it.'));
    }

    public function finish(Request $request, FollowDesk $desk): RedirectResponse|JsonResponse
    {
        $this->here($request);
        $desk->done($this->named($request, 'follow'), $this->plain($request->validate(['words' => ['nullable', 'string', 'max:300']], ['words.*' => 'Use at most 300 letters.'])['words'] ?? ''), $this->me($request));

        return $this->after($request, 'Done', 'It is off the list, with your name and the time.');
    }

    public function move(Request $request, FollowDesk $desk): RedirectResponse|JsonResponse
    {
        $this->here($request);
        $said = $request->validate(['due' => ['required', 'date_format:Y-m-d'], 'words' => ['required', 'string', 'min:3', 'max:200']], ['due.*' => 'Choose a day.', 'words.*' => 'Write why.']);
        $desk->move($this->named($request, 'follow'), $said['due'], $this->plain($said['words']), $this->centre($request), $this->me($request));

        return $this->after($request, 'Moved', 'The old day stays in the history.');
    }

    public function hand(Request $request, FollowDesk $desk): RedirectResponse|JsonResponse
    {
        $this->here($request);
        $desk->hand($this->named($request, 'follow'), $request->validate(['who' => ['required', 'uuid']], ['who.*' => 'Choose who does it.'])['who'], $this->centre($request), $this->me($request));

        return $this->after($request, 'Given', 'Your colleague gets a message.');
    }

    /** Who is asked first about a result that cannot wait. */
    public function duty(Request $request, ResultHands $hands): RedirectResponse
    {
        $this->here($request);
        abort_unless($this->me($request)->may(Ability::ShowResults) || $this->me($request)->may(Ability::SetUpLab), 403);
        $people = $request->validate(['people' => ['present', 'array', 'max:20'], 'people.*' => ['uuid', 'distinct']])['people'];
        $hands->choose(array_values($people), $this->me($request));

        return back()->with('message', $this->done('Saved', 'A result that cannot wait goes in this order.'));
    }

    private function after(Request $request, string $title, string $text): RedirectResponse|JsonResponse
    {
        return $request->expectsJson() ? response()->json(['message' => $this->done($title, $text)]) : back()->with('message', $this->done($title, $text));
    }

    private function plain(string $words): string
    {
        return str($words)->squish()->toString();
    }

    private function here(Request $request): void
    {
        $this->allow($request, Ability::FollowUp);
        $this->allow($request, Ability::SeePatients);
        abort_unless(app(FollowDesk::class)->on($this->centre($request)), 404);
    }
}
