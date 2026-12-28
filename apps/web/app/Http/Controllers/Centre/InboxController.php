<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Access\Ability;
use App\Inbox\OrderSets;
use App\Inbox\ResultInbox;
use App\Inbox\StandIns;
use App\Lab\LabWork;
use App\LabTrial\LabTrialReport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** All results that wait for one person, who stands in, and sets of tests. */
final class InboxController extends CentreController
{
    public function index(Request $request): Response|JsonResponse
    {
        $this->reads($request);
        // Tests whose results still come from the other system of the laboratory: nobody may wait for them here.
        $page = [...app(ResultInbox::class)->page($this->centre($request), $this->me($request)), 'elsewhere' => app(LabTrialReport::class)->elsewhere()];

        return $request->expectsJson() ? response()->json(['page' => $page])->header('Cache-Control', 'no-store, private') : Inertia::render('centre/Results', [...$this->frame($request), 'page' => $page]);
    }

    /** One result, opened inside the list. */
    public function look(Request $request): JsonResponse
    {
        $this->reads($request);
        $work = LabWork::query()->whereNotNull('released_id')->findOrFail($this->named($request, 'work'));

        return response()->json(['look' => app(ResultInbox::class)->look($work, $this->centre($request), $this->me($request))])->header('Cache-Control', 'no-store, private');
    }

    public function stand(Request $request): RedirectResponse
    {
        $this->reads($request);
        $said = $request->validate(['who' => ['required', 'uuid'], 'cover' => ['required', 'uuid'], 'first' => ['required', 'date_format:Y-m-d'], 'last' => ['required', 'date_format:Y-m-d']], ['who.*' => 'Choose who is away.', 'cover.*' => 'Choose who stands in.', 'first.*' => 'Choose the first day.', 'last.*' => 'Choose the last day.']);
        app(StandIns::class)->ask($said['who'], $said['cover'], $said['first'], $said['last'], $this->centre($request), $this->me($request));

        return back()->with('message', $this->done('Written down', 'Results go to this colleague on those days. A message is on its way.'));
    }

    public function end(Request $request): RedirectResponse
    {
        $this->reads($request);
        app(StandIns::class)->end($this->named($request, 'stand'), $this->me($request));

        return back()->with('message', $this->done('Ended', 'Nobody stands in from now on. Tell your colleague.'));
    }

    /* ---------- Sets of tests ---------- */

    public function keepSet(Request $request): RedirectResponse|JsonResponse
    {
        $this->orders($request);
        $said = $request->validate(['name' => ['required', 'string', 'min:2', 'max:40'], 'tests' => ['required', 'array', 'max:40'], 'tests.*' => ['uuid'], 'reason' => ['nullable', 'string', 'max:120'], 'all' => ['boolean']], ['name.*' => 'Give the set a short name, at most 40 letters.', 'tests.*' => 'Choose the tests first.', 'reason.*' => 'Use at most 120 letters.']);
        $set = app(OrderSets::class)->keep(str($said['name'])->squish()->toString(), array_values($said['tests']), str($said['reason'] ?? '')->squish()->toString(), $request->boolean('all'), $this->me($request));

        return $request->expectsJson() ? response()->json(['set' => ['id' => $set->id]], 201) : back()->with('message', $this->done('The set is kept', 'One tap picks these tests from now on.'));
    }

    public function dropSet(Request $request): RedirectResponse|JsonResponse
    {
        $this->orders($request);
        app(OrderSets::class)->away($this->named($request, 'bundle'), $this->me($request));

        return $request->expectsJson() ? response()->json(['gone' => true]) : back()->with('message', $this->done('Taken away', 'Orders that were made with it stay as they are.'));
    }

    private function reads(Request $request): void
    {
        abort_unless(ResultInbox::mayOpen($this->me($request)), 403);
        abort_unless(app(ResultInbox::class)->on($this->centre($request)), 404);
    }

    private function orders(Request $request): void
    {
        $this->allow($request, Ability::OrderTests);
        abort_unless(app(OrderSets::class)->on($this->centre($request)), 404);
    }
}
