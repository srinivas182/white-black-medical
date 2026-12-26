<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Access\Ability;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Look\Looks;
use App\Patients\Patient;
use App\Refusal;
use App\Specialists\SpecialistRules;
use App\Teeth\DentalItem;
use App\Teeth\DentalPlan;
use App\Teeth\ToothBook;
use App\Teeth\ToothReport;
use App\Updates\Updates;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Teeth: the chart, and plans with a price. Everybody who reads notes may look. Only a dentist or hygienist writes. */
final class TeethController extends CentreController
{
    public function index(Request $request, ToothReport $report): Response
    {
        $this->open($request, true);

        return Inertia::render('centre/TeethBoard', [...$this->frame($request), 'board' => $report->board($this->centre($request))]);
    }

    public function show(Request $request, ToothReport $report): Response
    {
        $this->open($request, false);

        return Inertia::render('centre/Teeth', [...$this->frame($request), 'file' => $report->file($this->patient($request), $this->centre($request), $this->me($request))]);
    }

    public function mark(Request $request, ToothBook $book, SpecialistRules $rules): RedirectResponse
    {
        $this->open($request, true);
        $said = $request->validate(['tooth' => ['required', 'integer'], 'what' => ['required', Rule::in(array_keys($rules->finds))], 'surfaces' => ['array'], 'surfaces.*' => [Rule::in(array_keys($rules->teeth['surfaces']))], 'words' => ['nullable', 'string', 'max:200'], 'key' => ['required', 'uuid']], ['what.*' => 'Choose what you see.', 'words.*' => 'Use at most 200 letters.']);
        $patient = $this->patient($request);
        $book->mark($patient, (int) $said['tooth'], $said['what'], $this->sides($said['surfaces'] ?? [], $rules), $this->words($said['words'] ?? ''), $said['key'], $this->me($request));

        return to_route('centre.teeth.file', $patient->id)->with('message', $this->done("Tooth {$said['tooth']} is written down", $rules->finds[$said['what']]['title']));
    }

    public function takeBack(Request $request, ToothBook $book): RedirectResponse
    {
        $this->open($request, true);
        $patient = $this->patient($request);
        $book->takeBack($patient, $this->named($request, 'mark'), $this->why($request), $this->me($request));

        return to_route('centre.teeth.file', $patient->id)->with('message', $this->done('Taken back', 'The old line stays, crossed out.'));
    }

    public function plan(Request $request, ToothBook $book, SpecialistRules $rules): RedirectResponse
    {
        $this->open($request, true);
        $said = $request->validate([
            'key' => ['required', 'uuid'], 'plan' => ['nullable', 'uuid'], 'title' => ['required', 'string', 'max:80'], 'other' => ['required', 'string', 'max:600'], 'risks' => ['required', 'string', 'max:600'],
            'items' => ['required', 'array', 'max:'.$rules->teeth['mostItems']], 'items.*.step' => ['required', 'integer', 'between:1,'.$rules->teeth['mostSteps']], 'items.*.tooth' => ['nullable', 'integer'], 'items.*.job' => ['required', Rule::in(array_keys($rules->jobs))],
            'items.*.surfaces' => ['array'], 'items.*.surfaces.*' => [Rule::in(array_keys($rules->teeth['surfaces']))], 'items.*.words' => ['nullable', 'string', 'max:200'], 'items.*.service' => ['nullable', 'uuid'],
        ], ['title.*' => 'Give the plan a short name.', 'other.*' => 'Write what else is possible, also doing nothing.', 'risks.*' => 'Write what can go wrong, in simple words.', 'items.required' => 'Put at least one thing in the plan.', 'items.*.job.*' => 'Choose what to do.', 'items.*.step.*' => 'Choose the visit.']);
        $patient = $this->patient($request);
        $items = array_map(fn (array $i): array => ['step' => (int) $i['step'], 'tooth' => isset($i['tooth']) ? (int) $i['tooth'] : null, 'surfaces' => $this->sides($i['surfaces'] ?? [], $rules), 'job' => $i['job'], 'words' => $this->words($i['words'] ?? ''), 'service' => $i['service'] ?? null], array_values($said['items']));
        $book->plan($patient, isset($said['plan']) ? DentalPlan::query()->where('patient_id', $patient->id)->whereKey((string) $said['plan'])->firstOrFail() : null, ['title' => $this->words($said['title']), 'other' => trim($said['other']), 'risks' => trim($said['risks'])], $items, $said['key'], $this->me($request));

        return to_route('centre.teeth.file', $patient->id)->with('message', $this->done('The plan is saved', 'The patient does not see it yet.'));
    }

    public function offer(Request $request, ToothBook $book): RedirectResponse
    {
        $this->open($request, true);
        $said = $request->validate(['total' => ['required', 'integer', 'min:0'], 'in_app' => ['boolean']]);
        $plan = $this->found($request);
        $told = $book->offer($plan, (int) $said['total'], $request->boolean('in_app'), $this->centre($request), $this->me($request));

        return to_route('centre.teeth.file', $plan->patient_id)->with('message', $this->done('The price stands still now', $told ? 'The patient gets a message and can answer in the app.' : 'Go through it with the patient, and write down the answer.'));
    }

    public function withdraw(Request $request, ToothBook $book): RedirectResponse
    {
        $this->open($request, true);
        $plan = $this->found($request);
        $book->withdraw($plan, $this->me($request));

        return to_route('centre.teeth.file', $plan->patient_id)->with('message', $this->done('You can change it now', 'The patient does not see it any more.'));
    }

    public function answer(Request $request, ToothBook $book): RedirectResponse
    {
        $this->open($request, true);
        $said = $request->validate(['yes' => ['required', 'boolean'], 'total' => ['required', 'integer'], 'by' => ['required_if:yes,true', 'nullable', Rule::in(['patient', 'parent', 'carer'])], 'who' => ['required', 'string', 'max:80'], 'because' => ['nullable', 'string', 'max:200']], ['by.*' => 'Choose who said yes.', 'who.*' => 'Write the name of who answered.']);
        $plan = $this->found($request);
        $yes = $request->boolean('yes');
        $book->answer($plan, $yes, ['by' => $said['by'] ?? 'patient', 'who' => $this->words($said['who']), 'way' => 'desk', 'because' => $this->words($said['because'] ?? '')], (int) $said['total'], $this->country($request), $this->me($request));

        return to_route('centre.teeth.file', $plan->patient_id)->with('message', $yes ? $this->done('The patient said yes', 'Now the visits can be booked.') : $this->done('The patient said no', 'That is a right. Nothing is planned.'));
    }

    public function finish(Request $request, ToothBook $book): RedirectResponse
    {
        $this->open($request, true);
        $said = $request->validate(['tooth' => ['nullable', 'integer'], 'looked' => ['accepted'], 'words' => ['nullable', 'string', 'max:500'], 'key' => ['required', 'uuid']], ['looked.*' => 'Look at the tooth and at the plan once more, then tick the box.', 'tooth.*' => 'Type the number of the tooth.']);
        $item = $this->item($request);
        $bill = $book->done($item, isset($said['tooth']) ? (int) $said['tooth'] : null, $this->words($said['words'] ?? ''), $said['key'], $this->country($request), $this->me($request));

        return to_route('centre.teeth.file', $item->patient_id)->with('message', $this->done('It is done', $bill));
    }

    public function back(Request $request, ToothBook $book): RedirectResponse
    {
        $this->open($request, true);
        $item = $this->item($request);
        $book->back($item, $this->why($request), $this->me($request));

        return to_route('centre.teeth.file', $item->patient_id)->with('message', $this->done('Taken back', 'It is open again, also in the chart. The old lines stay.'));
    }

    public function drop(Request $request, ToothBook $book): RedirectResponse
    {
        $this->open($request, true);
        $item = $this->item($request);
        $book->drop($item, $this->why($request), $this->me($request));

        return to_route('centre.teeth.file', $item->patient_id)->with('message', $this->done('Left out', 'With your reason.'));
    }

    public function end(Request $request, ToothBook $book): RedirectResponse
    {
        $this->open($request, true);
        $plan = $this->found($request);
        $book->end($plan, $this->why($request), $this->me($request));

        return to_route('centre.teeth.file', $plan->patient_id)->with('message', $this->done('The plan is closed', 'What was done stays in the chart.'));
    }

    public function paper(Request $request, ToothReport $report, Looks $looks): Response
    {
        $this->open($request, false);
        $plan = $this->found($request);
        $plan->state === 'draft' && throw new Refusal('First show the plan to the patient. Then the price stands still.');
        $patient = $plan->patient;

        return Inertia::render('centre/DentalPaper', ['plan' => $report->plan($plan, $patient, $this->country($request), StaffMember::query()->get()->keyBy('id')), 'patient' => ['id' => $patient->id, 'name' => $patient->name(), 'number' => $patient->file_number], 'centre' => $looks->of($this->centre($request))->name()]);
    }

    /**
     * @param  array<mixed>  $said
     * @return list<string>
     */
    private function sides(array $said, SpecialistRules $rules): array
    {
        return array_values(array_map(strval(...), array_intersect(array_keys($rules->teeth['surfaces']), $said)));
    }

    private function words(string $said): string
    {
        return str($said)->squish()->toString();
    }

    private function why(Request $request): string
    {
        return $this->words((string) $request->validate(['why' => ['required', 'string', 'min:3', 'max:200']], ['why.*' => 'Say why in a few words.'])['why']);
    }

    private function patient(Request $request): Patient
    {
        return Patient::query()->findOrFail($this->named($request, 'patient'));
    }

    private function found(Request $request): DentalPlan
    {
        return DentalPlan::query()->with('patient')->findOrFail($this->named($request, 'plan'));
    }

    private function item(Request $request): DentalItem
    {
        return DentalItem::query()->with('plan')->where('plan_id', $this->named($request, 'plan'))->findOrFail($this->named($request, 'item'));
    }

    private function country(Request $request): Country
    {
        return Country::of($this->centre($request)->country);
    }

    private function open(Request $request, bool $writes): void
    {
        $this->allow($request, $writes ? Ability::TreatTeeth : Ability::ReadNotes);
        abort_unless(app(Updates::class)->has(ToothBook::UPDATE, $this->centre($request)), 404);
    }
}
