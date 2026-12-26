<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Access\Ability;
use App\Country\Country;
use App\Patients\Patient;
use App\Programmes\CarePlan;
use App\Programmes\PlanStep;
use App\Programmes\ProgrammeBook;
use App\Programmes\ProgrammeReport;
use App\Programmes\ProgrammeRules;
use App\Updates\Updates;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Care programmes: who is due, who is late, and what was done. Only for people who give care. Website and care app. */
final class ProgrammesController extends CentreController
{
    public function index(Request $request, ProgrammeReport $report): Response
    {
        $this->open($request);

        return Inertia::render('centre/Programmes', [...$this->frame($request), 'board' => $report->board($this->centre($request))]);
    }

    public function list(Request $request, ProgrammeReport $report): JsonResponse
    {
        $this->open($request);

        return response()->json(['board' => $report->board($this->centre($request))])->header('Cache-Control', 'no-store, private');
    }

    public function create(Request $request, ProgrammeReport $report): Response
    {
        $this->open($request);

        return Inertia::render('centre/PlanNew', [...$this->frame($request), 'form' => $report->form(Patient::query()->findOrFail($this->named($request, 'patient')), $this->centre($request)), 'kind' => $request->string('kind')->toString(), 'day' => $request->string('day')->toString()]);
    }

    public function store(Request $request, ProgrammeBook $book): RedirectResponse
    {
        $this->open($request);
        $patient = Patient::query()->findOrFail($this->named($request, 'patient'));
        $said = $request->validate([
            'kind' => ['required', 'string'], 'base' => ['nullable', 'date_format:Y-m-d', 'required_if:kind,pregnancy,afterbirth'], 'months' => ['array'], 'months.*' => ['integer', 'between:1,12'],
            'by' => ['required', Rule::in(['patient', 'parent', 'carer'])], 'because' => ['nullable', 'string', 'max:200'], 'agreed' => ['accepted'], 'remind' => ['boolean'], 'in_app' => ['boolean'],
        ], ['kind.*' => 'Choose a programme.', 'base.*' => 'Choose the day.', 'by.*' => 'Choose who said yes.', 'agreed.*' => 'Ask first, then tick the box.', 'because.*' => 'Use at most 200 letters.']);
        $plan = $book->start($patient, $said['kind'], $said['base'] ?? '', array_map(intval(...), $said['months'] ?? []), ['by' => $said['by'], 'because' => str($said['because'] ?? '')->squish()->toString()], $request->boolean('remind'), $request->boolean('in_app'), $this->country($request), $this->me($request));

        return to_route('centre.plan', $plan->id)->with('message', $this->done('The programme has begun', $plan->ready ? 'It stands on the list when it is time.' : 'Now copy what stands in the booklet. No reminder goes out before that.'));
    }

    public function show(Request $request, ProgrammeReport $report): Response
    {
        $this->open($request);

        return Inertia::render('centre/Plan', [...$this->frame($request), 'plan' => $report->file($this->plan($request), $this->centre($request), $this->me($request))]);
    }

    public function finish(Request $request, ProgrammeBook $book, ProgrammeRules $rules): RedirectResponse
    {
        $this->open($request);
        $step = $this->step($request);
        $said = $request->validate([
            'key' => ['required', 'uuid'], 'day' => ['nullable', 'date_format:Y-m-d'], 'words' => ['nullable', 'string', 'max:500'], 'because' => ['nullable', 'string', 'max:300'],
            'doses' => ['array'], 'doses.*.how' => ['required', Rule::in(['here', 'before', 'not'])], 'doses.*.day' => ['nullable', 'date_format:Y-m-d'], 'doses.*.batch' => ['nullable', 'string', 'max:40'],
            'doses.*.stock' => ['nullable', 'uuid'], 'doses.*.why' => ['nullable', Rule::in(array_keys($rules->whys()))],
        ], ['day.*' => 'Choose the day.', 'words.*' => 'Use at most 500 letters.', 'doses.*.how.*' => 'Say for each vaccine what became of it.', 'doses.*.day.*' => 'Choose the day.']);
        $doses = array_map(fn (array $d): array => ['how' => $d['how'], 'day' => $d['day'] ?? null, 'batch' => str($d['batch'] ?? '')->squish()->toString(), 'stock' => $d['stock'] ?? null, 'why' => $d['why'] ?? ''], $said['doses'] ?? []);
        $country = $this->country($request);
        $book->done($step, $said['day'] ?? $country->today()->toDateString(), str($said['words'] ?? '')->squish()->toString(), $doses, str($said['because'] ?? '')->squish()->toString(), $said['key'], $country, $this->me($request));

        return to_route('centre.plan', $step->plan_id)->with('message', $this->done('Written down', 'With your name and the time.'));
    }

    public function booklet(Request $request, ProgrammeBook $book): RedirectResponse
    {
        $this->open($request);
        $plan = $this->plan($request);
        $book->booklet($plan, $this->me($request));

        return to_route('centre.plan', $plan->id)->with('message', $this->done('The booklet is copied', 'What is still open is due now.'));
    }

    public function back(Request $request, ProgrammeBook $book): RedirectResponse
    {
        $this->open($request);
        $step = $this->step($request);
        $book->back($step, $this->why($request), $this->me($request));

        return to_route('centre.plan', $step->plan_id)->with('message', $this->done('Taken back', 'The step is open again. The old line stays.'));
    }

    public function skip(Request $request, ProgrammeBook $book): RedirectResponse
    {
        $this->open($request);
        $step = $this->step($request);
        $book->skip($step, $this->why($request), $this->country($request), $this->me($request));

        return to_route('centre.plan', $step->plan_id)->with('message', $this->done('Left out', 'With your reason.'));
    }

    public function move(Request $request, ProgrammeBook $book): RedirectResponse
    {
        $this->open($request);
        $step = $this->step($request);
        $day = $request->validate(['day' => ['required', 'date_format:Y-m-d']], ['day.*' => 'Choose the new day.'])['day'];
        $book->move($step, $day, $this->why($request), $this->country($request), $this->me($request));

        return to_route('centre.plan', $step->plan_id)->with('message', $this->done('Moved', 'The reminder moves with it.'));
    }

    public function recount(Request $request, ProgrammeBook $book): RedirectResponse
    {
        $this->open($request);
        $plan = $this->plan($request);
        $base = $request->validate(['base' => ['nullable', 'date_format:Y-m-d', Rule::requiredIf($plan->kind !== 'vaccines')]], ['base.*' => 'Choose the day.'])['base'] ?? '';
        $book->recount($plan, $base, $this->country($request), $this->me($request));

        return to_route('centre.plan', $plan->id)->with('message', $this->done('Counted again', 'What is done stays as it is.'));
    }

    public function call(Request $request, ProgrammeBook $book): RedirectResponse
    {
        $plan = $this->called($request, $book);

        return back(fallback: route('centre.plan', $plan->id))->with('message', $this->done('Written down', 'The others see that you called.'));
    }

    public function callInApp(Request $request, ProgrammeBook $book, ProgrammeReport $report): JsonResponse
    {
        $this->called($request, $book);

        return $this->list($request, $report);
    }

    public function phone(Request $request, ProgrammeBook $book): RedirectResponse
    {
        $this->open($request);
        $plan = $this->plan($request);
        $book->phone($plan, $request->boolean('remind'), $request->boolean('in_app'), $this->me($request));

        return to_route('centre.plan', $plan->id)->with('message', $this->done('Saved', $request->boolean('remind') ? 'Reminders go to the phone in the file. They never say why.' : 'No reminder goes out.'));
    }

    public function stop(Request $request, ProgrammeBook $book): RedirectResponse
    {
        $this->open($request);
        $plan = $this->plan($request);
        $said = $request->validate(['why' => ['required', 'string'], 'words' => ['nullable', 'string', 'max:300'], 'day' => ['nullable', 'date_format:Y-m-d']], ['why.*' => 'Choose why it stops.', 'words.*' => 'Use at most 300 letters.']);
        $visits = $book->stop($plan, $said['why'], str($said['words'] ?? '')->squish()->toString(), $this->country($request), $this->me($request));
        $text = 'No reminder of it goes out any more.'.($visits === [] ? '' : ' Still booked: '.implode('; ', $visits).'. Look if the visit is still wanted.');

        // The next programme is offered, never begun by itself.
        return $said['why'] === 'born'
            ? to_route('centre.plan.new', ['patient' => $plan->patient_id, 'kind' => 'afterbirth', 'day' => $said['day'] ?? ''])->with('message', $this->done('The programme has ended', $text))
            : to_route('centre.plan', $plan->id)->with('message', $this->done('The programme has ended', $text));
    }

    private function called(Request $request, ProgrammeBook $book): CarePlan
    {
        $this->open($request);
        $plan = $this->plan($request);
        $said = $request->validate(['result' => ['required', 'string'], 'words' => ['nullable', 'string', 'max:200']], ['result.*' => 'Choose what came of it.', 'words.*' => 'Use at most 200 letters.']);
        $book->call($plan, $said['result'], str($said['words'] ?? '')->squish()->toString(), $this->me($request));

        return $plan;
    }

    private function why(Request $request): string
    {
        return str((string) $request->validate(['why' => ['required', 'string', 'min:3', 'max:200']], ['why.*' => 'Say why in a few words.'])['why'])->squish()->toString();
    }

    private function plan(Request $request): CarePlan
    {
        return CarePlan::query()->findOrFail($this->named($request, 'plan'));
    }

    private function step(Request $request): PlanStep
    {
        return PlanStep::query()->with('plan')->where('plan_id', $this->named($request, 'plan'))->findOrFail($this->named($request, 'step'));
    }

    private function country(Request $request): Country
    {
        return Country::of($this->centre($request)->country);
    }

    private function open(Request $request): void
    {
        $this->allow($request, Ability::GiveCare);
        abort_unless(app(Updates::class)->has(ProgrammeBook::UPDATE, $this->centre($request)), 404);
    }
}
