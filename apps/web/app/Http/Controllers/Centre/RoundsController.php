<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Access\Ability;
use App\Country\Country;
use App\Patients\Patient;
use App\Rounds\Round;
use App\Rounds\RoundBook;
use App\Rounds\RoundReport;
use App\Specialists\PeopleCareRules;
use App\Specialists\SpecialistBook;
use App\Updates\Updates;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Visits at home. Website: plan and answer. Care app: the list of the day, also without internet. */
final class RoundsController extends CentreController
{
    public function index(Request $request): Response
    {
        $this->open($request, Ability::GoRound);

        return Inertia::render('centre/RoundsBoard', [...$this->frame($request), 'board' => app(RoundReport::class)->board($this->centre($request), $this->me($request))]);
    }

    public function create(Request $request): Response
    {
        $this->open($request, Ability::PlanRounds);
        $patient = $this->patient($request);

        return Inertia::render('centre/RoundNew', [...$this->frame($request), 'patient' => app(SpecialistBook::class)->who($patient), 'plan' => app(RoundReport::class)->forPlan($patient, $this->country($request))]);
    }

    public function store(Request $request, PeopleCareRules $rules): RedirectResponse
    {
        $this->open($request, Ability::PlanRounds);
        $said = $request->validate([
            'key' => ['required', 'uuid'], 'who' => ['required', 'uuid'], 'day' => ['required', 'date_format:Y-m-d'], 'address' => ['required', 'string', 'min:5', 'max:200'], 'why' => ['required', 'string', 'max:200'], 'careful' => ['nullable', 'string', 'max:200'],
            'tasks' => ['array'], 'tasks.*' => [Rule::in(array_keys($rules->rounds['tasks']))], 'own' => ['nullable', 'string', 'max:200'], 'asked' => ['accepted'],
        ], ['who.*' => 'Choose who goes.', 'day.*' => 'Choose the day.', 'address.*' => 'Write how to find the home.', 'why.*' => 'Write in simple words why somebody goes.', 'asked.*' => 'First ask if a visit at home is fine.']);
        $tasks = array_map(fn (string $k): array => ['key' => $k, 'title' => $rules->rounds['tasks'][$k]], array_values(array_unique($said['tasks'] ?? [])));
        trim($said['own'] ?? '') === '' || $tasks[] = ['key' => 'own', 'title' => str($said['own'])->squish()->toString()];

        if ($tasks === [] || count($tasks) > (int) $rules->rounds['mostTasks']) {
            return back()->withErrors(['tasks' => 'Choose at least one thing to do.']);
        }

        app(RoundBook::class)->plan($this->patient($request), $said['who'], $said['day'], ['address' => str($said['address'])->squish()->toString(), 'why' => trim($said['why']), 'careful' => trim($said['careful'] ?? ''), 'tasks' => $tasks], $said['key'], $this->country($request), $this->me($request));

        return to_route('centre.rounds')->with('message', $this->done('The visit is planned', 'It stands in the app on that day.'));
    }

    public function move(Request $request): RedirectResponse
    {
        $this->open($request, Ability::PlanRounds);
        $said = $request->validate(['who' => ['required', 'uuid'], 'day' => ['required', 'date_format:Y-m-d']], ['who.*' => 'Choose who goes.', 'day.*' => 'Choose the day.']);
        app(RoundBook::class)->move($this->round($request), $said['who'], $said['day'], $this->country($request), $this->me($request));

        return to_route('centre.rounds')->with('message', $this->done('Changed', 'A phone without internet still has the old list. Call, if it is for today.'));
    }

    public function off(Request $request): RedirectResponse
    {
        $this->open($request, Ability::PlanRounds);
        app(RoundBook::class)->off($this->round($request), $this->words($request, 'why'), $this->me($request));

        return to_route('centre.rounds')->with('message', $this->done('Cancelled', 'A phone without internet still has the old list. Call, if it is for today.'));
    }

    public function seen(Request $request): RedirectResponse
    {
        $this->open($request, Ability::PlanRounds);
        app(RoundBook::class)->seen($this->round($request), $this->words($request, 'words'), $this->me($request));

        return to_route('centre.rounds')->with('message', $this->done('Written down', 'It is off the list.'));
    }

    public function pack(Request $request): JsonResponse
    {
        $this->open($request, Ability::GoRound);

        return response()->json(['pack' => app(RoundReport::class)->pack($this->centre($request), $this->me($request))])->header('Cache-Control', 'no-store, private');
    }

    /** Works also when the update was taken back: somebody has stood at that door. */
    public function answer(Request $request, PeopleCareRules $rules): JsonResponse
    {
        $this->allow($request, Ability::GoRound);
        $said = $request->validate(['key' => ['required', 'uuid'], 'at' => ['required', 'date'], 'state' => ['required', Rule::in(array_keys($rules->rounds['states']))], 'tasks' => ['array', 'max:20'], 'tasks.*' => [Rule::in(['done', 'not'])], 'words' => ['nullable', 'string', 'max:1500'], 'need' => ['required', Rule::in(array_keys($rules->rounds['needs']))]]);
        app(RoundBook::class)->answer($this->named($request, 'round'), ['state' => $said['state'], 'tasks' => $said['tasks'] ?? [], 'words' => trim($said['words'] ?? ''), 'need' => $said['need']], $said['key'], Carbon::parse($said['at']), $this->centre($request), $this->me($request));

        return response()->json(['ok' => true]);
    }

    private function words(Request $request, string $name): string
    {
        return str((string) $request->validate([$name => ['required', 'string', 'min:3', 'max:300']], ["{$name}.*" => 'Write a few words.'])[$name])->squish()->toString();
    }

    private function round(Request $request): Round
    {
        return Round::query()->findOrFail($this->named($request, 'round'));
    }

    private function patient(Request $request): Patient
    {
        return Patient::query()->findOrFail($this->named($request, 'patient'));
    }

    private function country(Request $request): Country
    {
        return Country::of($this->centre($request)->country);
    }

    private function open(Request $request, Ability $ability): void
    {
        $this->allow($request, $ability);
        abort_unless(app(Updates::class)->has(RoundBook::UPDATE, $this->centre($request)), 404);
    }
}
