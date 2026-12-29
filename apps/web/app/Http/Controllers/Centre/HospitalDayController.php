<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Access\Ability;
use App\Country\Country;
use App\HospitalDay\DayDesk;
use App\HospitalDay\DayPages;
use App\HospitalDay\MealDesk;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** The ward answers what patients need and ask, and releases what they may know. The kitchen reads who eats what. */
final class HospitalDayController extends CentreController
{
    public function index(Request $request): Response|JsonResponse
    {
        $this->open($request, Ability::CareForDay);
        $page = app(DayPages::class)->board($this->centre($request), $this->me($request));

        return $this->app($request) ? response()->json(['page' => $page]) : Inertia::render('centre/PatientDay', [...$this->frame($request), 'board' => $page]);
    }

    public function stay(Request $request): Response|JsonResponse
    {
        $this->open($request, Ability::CareForDay);
        $page = app(DayPages::class)->stay($this->named($request, 'stay'), $this->centre($request), $this->me($request));

        return $this->app($request) ? response()->json(['page' => $page]) : Inertia::render('centre/StayDay', [...$this->frame($request), 'day' => $page]);
    }

    public function line(Request $request, DayDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::CareForDay);
        $said = $request->validate(['words' => ['required', 'string', 'min:3', 'max:160'], 'day' => ['required', 'date_format:Y-m-d'], 'at' => ['nullable', 'date_format:H:i'], 'task' => ['nullable', 'uuid'], 'read' => ['accepted'], 'key' => ['required', 'uuid']],
            ['words.*' => 'Write it for the patient, 3 to 160 letters.', 'day.*' => 'Choose today or tomorrow.', 'at.*' => 'Write a time like 14:30, or leave it empty.', 'read.*' => 'Read it once more, then tick the box.']);
        $desk->line($this->named($request, 'stay'), ['words' => $this->plain($said['words']), 'day' => $said['day'], 'at' => $said['at'] ?? null, 'task' => $said['task'] ?? null, 'key' => $said['key']], Country::of($this->centre($request)->country), $this->me($request));

        return $this->toStay($request, 'The patient sees it now', 'You can take it away at any time.');
    }

    public function lineEnds(Request $request, DayDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::CareForDay);
        $done = $request->route('end') === 'done';
        $desk->lineEnds($this->named($request, 'stay'), $this->named($request, 'dayline'), $done, $this->me($request));

        return $this->toStay($request, $done ? 'Done' : 'Taken away', $done ? 'The patient sees that it is done.' : 'The patient does not see it any more.');
    }

    public function need(Request $request, DayDesk $desk): RedirectResponse|JsonResponse
    {
        $this->open($request, Ability::CareForDay);
        $step = $request->route('step') === 'coming' ? 'coming' : 'done';
        $desk->answer($this->named($request, 'stay'), $this->named($request, 'patientneed'), $step, $this->me($request));
        [$title, $text] = $step === 'coming' ? ['The patient knows that you come', 'Your name stands there.'] : ['Done', 'With your name and the time.'];

        return $this->app($request) ? response()->json(['message' => $this->done($title, $text)]) : ($request->input('to') === 'stay' ? $this->toStay($request, $title, $text) : to_route('centre.patientday')->with('message', $this->done($title, $text)));
    }

    public function reply(Request $request, DayDesk $desk): RedirectResponse|JsonResponse
    {
        $this->open($request, Ability::RoundWards);
        $said = $request->validate(['talked' => ['boolean'], 'words' => ['nullable', 'required_unless:talked,true,1', 'string', 'min:2', 'max:400']], ['words.*' => 'Write a short answer, or say that you talked about it.']);
        $desk->reply($this->named($request, 'stay'), $this->named($request, 'roundquestion'), $request->boolean('talked') ? null : $this->plain($said['words'] ?? ''), $this->me($request));
        [$title, $text] = $request->boolean('talked') ? ['Written down', 'The patient sees that you talked about it.'] : ['Answered', 'The patient can read it now.'];

        return $this->app($request) ? response()->json(['message' => $this->done($title, $text)]) : ($request->input('to') === 'round' ? to_route('centre.stayround', $this->named($request, 'stay'))->with('message', $this->done($title, $text)) : $this->toStay($request, $title, $text));
    }

    public function food(Request $request, MealDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::CareForDay);
        $said = $request->validate(['eats' => ['required', 'boolean'], 'kind' => ['nullable', 'uuid'], 'words' => ['nullable', 'string', 'max:200'], 'key' => ['required', 'uuid']], ['eats.*' => 'Choose if this person may eat.', 'kind.*' => 'Choose a kind of food.', 'words.*' => 'At most 200 letters.']);
        $desk->rule($this->named($request, 'stay'), ['eats' => (bool) $said['eats'], 'kind' => $said['eats'] ? $said['kind'] ?? null : null, 'words' => $this->plain($said['words'] ?? '') ?: null, 'key' => $said['key']], $this->me($request));

        return $this->toStay($request, 'Written down', 'It counts at once, for the kitchen and for the phone of the patient. If a tray is on its way, call the kitchen.');
    }

    public function choose(Request $request, MealDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::CareForDay);
        $said = $request->validate(['day' => ['required', 'date_format:Y-m-d'], 'meal' => ['required', 'uuid'], 'dish' => ['nullable', 'uuid'], 'sure' => ['boolean'], 'key' => ['required', 'uuid']], ['dish.*' => 'Choose a dish.', 'meal.*' => 'Choose a meal.', 'day.*' => 'Choose a day.']);
        $desk->choose($this->named($request, 'stay'), ['day' => $said['day'], 'meal' => $said['meal'], 'dish' => $said['dish'] ?? null, 'sure' => $request->boolean('sure'), 'key' => $said['key']], Country::of($this->centre($request)->country), $this->me($request));

        return $this->toStay($request, 'Chosen', 'After the end of the choice, call the kitchen too.');
    }

    public function kitchen(Request $request): Response
    {
        $this->open($request, Ability::SeeMeals);

        return Inertia::render('centre/Kitchen', [...$this->frame($request), 'list' => app(DayPages::class)->kitchen($this->centre($request), $this->me($request), $request->string('day')->toString(), $request->string('meal')->toString())]);
    }

    public function menu(Request $request): Response
    {
        $this->open($request, Ability::SetMeals);

        return Inertia::render('centre/FoodMenu', [...$this->frame($request), 'card' => app(DayPages::class)->menu()]);
    }

    public function saveKind(Request $request, MealDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::SetMeals);
        $said = $request->validate(['id' => ['nullable', 'uuid'], 'name' => ['required', 'string', 'min:2', 'max:80'], 'active' => ['boolean']], ['name.*' => 'Write a name, 2 to 80 letters.']);
        $desk->kind($said['id'] ?? null, $this->plain($said['name']), $request->boolean('active', true), $this->me($request));

        return $this->toMenu();
    }

    public function saveMeal(Request $request, MealDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::SetMeals);
        $said = $request->validate(['id' => ['nullable', 'uuid'], 'name' => ['required', 'string', 'min:2', 'max:80'], 'at' => ['required', 'date_format:H:i'], 'until' => ['required', 'date_format:H:i'], 'before' => ['boolean'], 'active' => ['boolean']], ['name.*' => 'Write a name, 2 to 80 letters.', 'at.*' => 'Write a time like 12:30.', 'until.*' => 'Write a time like 09:00.']);
        $desk->meal($said['id'] ?? null, ['name' => $this->plain($said['name']), 'at' => $said['at'], 'until' => $said['until'], 'day_before' => $request->boolean('before'), 'active' => $request->boolean('active', true)], $this->me($request));

        return $this->toMenu();
    }

    public function saveDish(Request $request, MealDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::SetMeals);
        $said = $request->validate(['id' => ['nullable', 'uuid'], 'name' => ['required', 'string', 'min:2', 'max:80'], 'words' => ['required', 'string', 'min:3', 'max:300'], 'meals' => ['required', 'array', 'max:8'], 'meals.*' => ['uuid'], 'kinds' => ['present', 'array', 'max:20'], 'kinds.*' => ['uuid'], 'days' => ['present', 'array', 'max:7'], 'days.*' => ['integer', Rule::in(range(1, 7))], 'active' => ['boolean']],
            ['name.*' => 'Write a name, 2 to 80 letters.', 'words.*' => 'Write what is in it, also nuts, milk, eggs, fish and wheat.', 'meals.*' => 'Choose at least one meal.']);
        $desk->dish($said['id'] ?? null, ['name' => $this->plain($said['name']), 'words' => $this->plain($said['words']), 'meals' => array_values($said['meals']), 'kinds' => array_values($said['kinds']), 'days' => array_values(array_unique(array_map(intval(...), $said['days']))), 'active' => $request->boolean('active', true)], $this->me($request));

        return $this->toMenu();
    }

    private function toMenu(): RedirectResponse
    {
        return to_route('centre.foodmenu')->with('message', $this->done('Saved', 'It counts from now on.'));
    }

    private function toStay(Request $request, string $title, string $text): RedirectResponse
    {
        return to_route('centre.stayday', $this->named($request, 'stay'))->with('message', $this->done($title, $text));
    }

    private function app(Request $request): bool
    {
        return $request->expectsJson() && ! $request->hasHeader('X-Inertia');
    }

    private function plain(string $words): string
    {
        return str($words)->squish()->toString();
    }

    private function open(Request $request, Ability $needs): void
    {
        abort_unless(app(DayDesk::class)->on($this->centre($request)), 404);
        $this->allow($request, $needs);
    }
}
