<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Access\Ability;
use App\Diary\Diary;
use App\Diary\Visit;
use App\Diary\VisitState;
use App\Http\Controllers\Vendor\DeliveriesController;
use App\Http\Middleware\PlacePage;
use App\Http\Requests\WayStepRequest;
use App\Updates\Updates;
use App\Ways\Way;
use App\Ways\WayBook;
use App\Ways\WayDesk;
use App\Ways\WayMark;
use App\Ways\WayReport;
use App\Ways\WayRules;
use App\Ways\WayVersion;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as File;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as AnyResponse;

/** Own steps of a centre: the board, the builder, and one visit on its way. Also for the care app, so parts are read by name. */
final class WaysController extends CentreController
{
    public function board(Request $request): Response
    {
        $this->open($request, Ability::SeeDiary);

        return Inertia::render('centre/Steps', [...$this->frame($request), ...app(WayReport::class)->board($this->centre($request), $this->me($request))]);
    }

    public function build(Request $request): Response
    {
        $this->open($request, Ability::PlanDiary);
        $way = $request->route('way') === null ? null : $this->way($request);

        return Inertia::render('centre/StepsBuild', [...$this->frame($request), ...app(WayReport::class)->build($way, $this->me($request))]);
    }

    public function save(Request $request): RedirectResponse
    {
        $this->open($request, Ability::PlanDiary);
        $rules = app(WayRules::class);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80', 'regex:/\p{L}/u'], 'services' => ['present', 'array', 'max:200'], 'services.*' => ['uuid'], 'steps' => ['required', 'array', 'max:40'],
            'steps.*.id' => ['required', 'string', 'max:40', 'regex:/^[a-z0-9-]+$/'], 'steps.*.key' => ['nullable', 'string', 'max:20'], 'steps.*.title' => ['nullable', 'string', 'max:60'], 'steps.*.note' => ['nullable', 'string', 'max:200'], 'steps.*.part' => ['required', Rule::in($rules->parts)],
            'steps.*.who' => ['required', Rule::in($rules->who())], 'steps.*.must' => ['boolean'], 'steps.*.sign' => ['boolean'], 'steps.*.place' => ['boolean'], 'steps.*.photo' => [Rule::in(['none', 'thing', 'person'])], 'steps.*.minutes' => ['nullable', 'integer'], 'then' => ['nullable', Rule::in(['ask', 'start'])],
        ], ['name.*' => 'Give this way a name, for example Doctor visit.', 'steps.*.title.*' => 'The name of a step has at most 60 letters.', 'steps.*.note.*' => 'The hint has at most 200 letters.', 'steps.*.minutes.*' => 'Type whole minutes.', 'steps.*' => 'Look at the steps again.']);
        $desk = app(WayDesk::class);
        $draft = $desk->save($request->route('way') === null ? null : $this->way($request), trim($data['name']), array_values($data['services']), array_values($data['steps']), $this->me($request));
        $way = $draft->way;

        match ($data['then'] ?? null) {
            'ask' => $desk->ask($way, $this->me($request)), 'start' => $desk->start($way, $this->me($request)), default => null,
        };

        return to_route('centre.steps.build', $way->id)->with('message', match ($data['then'] ?? null) {
            'ask' => $this->done('The owner is asked', 'It counts when the owner says yes.'),
            'start' => $this->done('It counts from now on', 'For everybody who arrives from now. Who is here already goes on as before.'),
            default => $this->done('Saved as a draft', 'Nothing has changed for patients yet.'),
        });
    }

    public function start(Request $request): RedirectResponse
    {
        $this->open($request, Ability::PlanDiary);
        app(WayDesk::class)->start($this->way($request), $this->me($request));

        return $this->built($request, 'It counts from now on', 'For everybody who arrives from now. Who is here already goes on as before.');
    }

    public function refuse(Request $request): RedirectResponse
    {
        $this->open($request, Ability::PlanDiary);
        app(WayDesk::class)->refuse($this->way($request), $this->why($request, 'Say what has to change.'), $this->me($request));

        return $this->built($request, 'You said not yet', 'The practice manager reads why.');
    }

    public function stop(Request $request): RedirectResponse
    {
        $this->open($request, Ability::PlanDiary);
        app(WayDesk::class)->stop($this->way($request), $this->me($request));

        return $this->built($request, 'Not in use any more', 'New visits go without these steps. Nothing is deleted.');
    }

    public function again(Request $request): RedirectResponse
    {
        $this->open($request, Ability::PlanDiary);
        $old = WayVersion::query()->with('way')->where('way_id', $this->way($request)->id)->findOrFail($this->part($request, 'version'));
        app(WayDesk::class)->again($old, $this->me($request));

        return $this->built($request, "Version {$old->number} is your draft now", 'Look at it, then let it count.');
    }

    /** The visit on its way. When a step asks for the place, the browser needs a fresh page. */
    public function visit(Request $request): AnyResponse
    {
        $this->open($request, Ability::SeeDiary);
        $visit = $this->found($request);
        $way = app(WayReport::class)->visit($visit, $this->centre($request), $this->me($request)) ?? abort(404);

        if ($way['place'] && $request->hasHeader('X-Inertia')) {
            $request->session()->reflash();

            return Inertia::location($request->fullUrl());
        }

        $request->attributes->set(PlacePage::class, $way['place']);

        return Inertia::render('centre/VisitSteps', [...$this->frame($request), 'visit' => $visit->id, 'way' => $way, 'mayMove' => $this->me($request)->may(Ability::BookVisits)])->toResponse($request);
    }

    public function finish(WayStepRequest $request): RedirectResponse
    {
        $this->write($request, 'done');

        return to_route('centre.visit.steps', $this->part($request, 'visit'));
    }

    public function skip(Request $request): RedirectResponse
    {
        $this->write($request, 'skip');

        return to_route('centre.visit.steps', $this->part($request, 'visit'));
    }

    public function back(Request $request): RedirectResponse
    {
        $this->write($request, 'back');

        return to_route('centre.visit.steps', $this->part($request, 'visit'))->with('message', $this->done('The step is open again', 'What was there before stays in the history.'));
    }

    /** Goes in, or is done. The same rules as in the diary and the queue. */
    public function move(Request $request): RedirectResponse
    {
        $this->open($request, Ability::BookVisits);
        $to = VisitState::from((string) $request->validate(['to' => ['required', Rule::in(['inside', 'done'])]])['to']);
        app(Diary::class)->step($this->found($request), $to, $this->centre($request), $this->me($request));

        return to_route('centre.visit.steps', $this->part($request, 'visit'));
    }

    public function photo(Request $request): File
    {
        $this->open($request, Ability::GiveCare);
        $mark = WayMark::query()->with('proof')->where('visit_id', $this->found($request)->id)->findOrFail($this->part($request, 'mark'));

        return DeliveriesController::picture($mark->proof === null ? null : app(WayBook::class)->photo($mark->proof));
    }

    // The care app

    public function boardInApp(Request $request): JsonResponse
    {
        $this->open($request, Ability::SeeDiary);

        return response()->json(['rows' => app(WayReport::class)->board($this->centre($request), $this->me($request))['rows']]);
    }

    public function visitInApp(Request $request): JsonResponse
    {
        $this->open($request, Ability::SeeDiary);

        return response()->json(['way' => app(WayReport::class)->visit($this->found($request), $this->centre($request), $this->me($request)) ?? abort(404)]);
    }

    public function finishInApp(WayStepRequest $request): JsonResponse
    {
        $this->write($request, 'done');

        return $this->visitInApp($request);
    }

    public function skipInApp(Request $request): JsonResponse
    {
        $this->write($request, 'skip');

        return $this->visitInApp($request);
    }

    public function backInApp(Request $request): JsonResponse
    {
        $this->write($request, 'back');

        return $this->visitInApp($request);
    }

    private function write(Request $request, string $what): void
    {
        $this->open($request, Ability::SeeDiary);
        $book = app(WayBook::class);
        [$visit, $step, $centre, $me] = [$this->found($request), $this->part($request, 'step'), $this->centre($request), $this->me($request)];

        if ($request instanceof WayStepRequest) {
            $book->done($visit, $step, $request->said(), $centre, $me);

            return;
        }

        $key = (string) $request->validate(['key' => ['required', 'uuid']])['key'];
        $why = $this->why($request, $what === 'skip' ? 'Say why this step is left out.' : 'Say what was wrong.');
        $what === 'skip' ? $book->skip($visit, $step, $why, $key, $centre, $me) : $book->back($visit, $step, $why, $key, $centre, $me);
    }

    private function why(Request $request, string $words): string
    {
        return trim((string) $request->validate(['why' => ['required', 'string', 'min:3', 'max:300', 'regex:/\p{L}/u']], ['why.*' => $words])['why']);
    }

    private function open(Request $request, Ability $ability): void
    {
        $this->allow($request, $ability);
        abort_unless(app(Updates::class)->has(WayBook::UPDATE, $this->centre($request)), 404);
    }

    private function built(Request $request, string $title, string $text): RedirectResponse
    {
        return to_route('centre.steps.build', $this->part($request, 'way'))->with('message', $this->done($title, $text));
    }

    private function way(Request $request): Way
    {
        return Way::query()->findOrFail($this->part($request, 'way'));
    }

    private function found(Request $request): Visit
    {
        return Visit::query()->findOrFail($this->part($request, 'visit'));
    }

    private function part(Request $request, string $name): string
    {
        $part = $request->route($name);

        return is_string($part) ? $part : abort(404);
    }
}
