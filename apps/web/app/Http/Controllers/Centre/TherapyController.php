<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Access\Ability;
use App\Country\Country;
use App\Patients\Patient;
use App\Specialists\SpecialistBook;
use App\Specialists\SpecialistRules;
use App\Therapy\TherapyBook;
use App\Therapy\TherapyPlan;
use App\Therapy\TherapyReport;
use App\Updates\Updates;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Therapy: goals, sessions, exercises for home. Everybody who reads notes may look. Only a therapist writes. */
final class TherapyController extends CentreController
{
    public function index(Request $request, TherapyReport $report): Response
    {
        $this->open($request, true);

        return Inertia::render('centre/TherapyBoard', [...$this->frame($request), 'board' => $report->board($this->centre($request))]);
    }

    public function create(Request $request, TherapyReport $report, SpecialistBook $book): Response
    {
        $this->open($request, false);
        $patient = Patient::query()->findOrFail($this->named($request, 'patient'));

        return Inertia::render('centre/TherapyNew', [...$this->frame($request), 'patient' => $book->who($patient), 'plans' => $report->of($patient), 'may' => $this->me($request)->may(Ability::GiveTherapy)]);
    }

    public function store(Request $request, TherapyBook $book, SpecialistRules $rules): RedirectResponse
    {
        $this->open($request, true);
        $number = ['required', 'numeric', 'between:-1000,100000'];
        $said = $request->validate([
            'key' => ['required', 'uuid'], 'kind' => ['required', Rule::in(array_keys($rules->therapy['kinds']))], 'problem' => ['required', 'string', 'max:1000'], 'goal' => ['required', 'string', 'max:120'], 'measure' => ['required', 'string', 'max:60'], 'unit' => ['required', 'string', 'max:20'], 'start' => $number, 'target' => $number,
            'sessions' => ['required', 'integer', 'between:1,'.$rules->therapy['mostSessions']], 'stop_at' => ['required', 'integer', 'between:1,10'], 'by' => ['required', Rule::in(['patient', 'parent', 'carer'])], 'because' => ['nullable', 'string', 'max:200'], 'agreed' => ['accepted'], 'in_app' => ['boolean'],
        ], ['kind.*' => 'Choose the kind of therapy.', 'problem.*' => 'Write what you found.', 'goal.*' => 'Write the goal in the words of the patient.', 'measure.*' => 'Write what you measure.', 'unit.*' => 'Write in what you count it.', 'start.*' => 'Type a number.', 'target.*' => 'Type a number.', 'sessions.*' => "From 1 to {$rules->therapy['mostSessions']} sessions.", 'stop_at.*' => 'Choose at which pain the patient stops.', 'by.*' => 'Choose who said yes.', 'agreed.*' => 'Ask first, then tick the box.']);
        $clean = fn (string $k): string => str((string) ($said[$k] ?? ''))->squish()->toString();
        $plan = $book->start(Patient::query()->findOrFail($this->named($request, 'patient')), ['kind' => $said['kind'], 'problem' => trim($said['problem']), 'goal' => $clean('goal'), 'measure' => $clean('measure'), 'unit' => $clean('unit'), 'start' => (float) $said['start'], 'target' => (float) $said['target']], ['by' => $said['by'], 'because' => $clean('because')], (int) $said['sessions'], (int) $said['stop_at'], $request->boolean('in_app'), $said['key'], $this->country($request), $this->me($request));

        return to_route('centre.therapy.plan', $plan->id)->with('message', $this->done('The plan has begun', 'Now add the exercises for home.'));
    }

    public function show(Request $request, TherapyReport $report): Response
    {
        $this->open($request, false);

        return Inertia::render('centre/Therapy', [...$this->frame($request), 'file' => $report->file($this->plan($request), $this->centre($request), $this->me($request))]);
    }

    public function session(Request $request, TherapyBook $book): RedirectResponse
    {
        $this->open($request, true);
        $said = $request->validate(['key' => ['required', 'uuid'], 'day' => ['required', 'date_format:Y-m-d'], 'value' => ['nullable', 'numeric', 'between:-1000,100000'], 'pain' => ['nullable', 'integer', 'between:0,10'], 'words' => ['required', 'string', 'max:1000'], 'service' => ['nullable', 'uuid']], ['day.*' => 'Choose the day.', 'value.*' => 'Type a number.', 'words.*' => 'Write what you did.']);
        $plan = $this->plan($request);
        $bill = $book->session($plan, $said['day'], ['value' => isset($said['value']) ? (float) $said['value'] : null, 'pain' => isset($said['pain']) ? (int) $said['pain'] : null, 'words' => trim($said['words'])], $said['service'] ?? null, $said['key'], $this->country($request), $this->me($request));

        return to_route('centre.therapy.plan', $plan->id)->with('message', $this->done('The session is written down', $bill));
    }

    public function takeBack(Request $request, TherapyBook $book): RedirectResponse
    {
        $this->open($request, true);
        $plan = $this->plan($request);
        $book->takeBack($plan, $this->named($request, 'session'), $this->words($request, 'why', 200), $this->me($request));

        return to_route('centre.therapy.plan', $plan->id)->with('message', $this->done('Taken back', 'The old line stays, crossed out.'));
    }

    public function exercise(Request $request, TherapyBook $book): RedirectResponse
    {
        $this->open($request, true);
        $said = $request->validate(['title' => ['required', 'string', 'max:80'], 'how' => ['required', 'string', 'max:600'], 'amount' => ['required', 'string', 'max:80'], 'days' => ['array'], 'days.*' => ['integer', 'between:1,7'], 'instead' => ['nullable', 'uuid']], ['title.*' => 'Give it a short name.', 'how.*' => 'Write how to do it, in simple words.', 'amount.*' => 'Write how often and how long.']);
        $plan = $this->plan($request);
        $days = array_values(array_unique(array_map(intval(...), $said['days'] ?? [])));
        sort($days);
        $book->exercise($plan, ['title' => str($said['title'])->squish()->toString(), 'how' => trim($said['how']), 'amount' => str($said['amount'])->squish()->toString()], count($days) === 7 ? [] : $days, $said['instead'] ?? null, $this->country($request), $this->me($request));

        return to_route('centre.therapy.plan', $plan->id)->with('message', $this->done('The exercise is saved', $plan->in_app ? 'The patient sees it in the app from now on.' : 'It does not stand in the app. Print it or show it.'));
    }

    public function endExercise(Request $request, TherapyBook $book): RedirectResponse
    {
        $this->open($request, true);
        $plan = $this->plan($request);
        $book->endOf($plan, $this->named($request, 'exercise'), $this->country($request), $this->me($request));

        return to_route('centre.therapy.plan', $plan->id)->with('message', $this->done('Taken out', 'What was ticked before stays.'));
    }

    public function settings(Request $request, TherapyBook $book): RedirectResponse
    {
        $this->open($request, true);
        $said = $request->validate(['stop_at' => ['required', 'integer', 'between:1,10'], 'in_app' => ['boolean']]);
        $plan = $this->plan($request);
        $book->settings($plan, (int) $said['stop_at'], $request->boolean('in_app'), $this->me($request));

        return to_route('centre.therapy.plan', $plan->id)->with('message', $this->done('Saved', 'It counts from now on.'));
    }

    public function looked(Request $request, TherapyBook $book): RedirectResponse
    {
        $this->open($request, true);
        $plan = $this->plan($request);
        $book->looked($plan, $this->words($request, 'words', 300), $this->me($request));

        return to_route('centre.therapy.plan', $plan->id)->with('message', $this->done('Written down', 'The exercises are open again in the app.'));
    }

    public function end(Request $request, TherapyBook $book): RedirectResponse
    {
        $this->open($request, true);
        $plan = $this->plan($request);
        $book->end($plan, $this->words($request, 'words', 300), $this->me($request));

        return to_route('centre.therapy.plan', $plan->id)->with('message', $this->done('The plan is closed', 'The exercises are gone from the app.'));
    }

    private function words(Request $request, string $name, int $most): string
    {
        return str((string) $request->validate([$name => ['required', 'string', 'min:3', "max:{$most}"]], ["{$name}.*" => 'Write a few words.'])[$name])->squish()->toString();
    }

    private function plan(Request $request): TherapyPlan
    {
        return TherapyPlan::query()->findOrFail($this->named($request, 'plan'));
    }

    private function country(Request $request): Country
    {
        return Country::of($this->centre($request)->country);
    }

    private function open(Request $request, bool $writes): void
    {
        $this->allow($request, $writes ? Ability::GiveTherapy : Ability::ReadNotes);
        abort_unless(app(Updates::class)->has(TherapyBook::UPDATE, $this->centre($request)), 404);
    }
}
