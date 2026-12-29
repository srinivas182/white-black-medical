<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Access\Ability;
use App\Care\Measures;
use App\FirstHour\Arrival;
use App\FirstHour\ArrivalBook;
use App\FirstHour\ArrivalPages;
use App\FirstHour\HourFormDesk;
use App\FirstHour\HourRules;
use App\Look\Looks;
use App\Trips\CardDoor;
use App\Trips\TripRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** The first hour in the emergency department. */
final class FirstHourController extends CentreController
{
    public function index(Request $request, ArrivalPages $pages): Response
    {
        $this->open($request);

        return Inertia::render('centre/FirstHour', [...$this->frame($request), 'board' => $pages->board($this->centre($request), $this->me($request))]);
    }

    public function show(Request $request, ArrivalPages $pages): Response
    {
        $this->open($request);

        return Inertia::render('centre/ArrivalOne', [...$this->frame($request), 'page' => $pages->one($this->named($request, 'arrival'), $this->centre($request), $this->me($request))]);
    }

    public function come(Request $request, ArrivalBook $book, HourRules $rules): RedirectResponse
    {
        $this->open($request);
        $said = $request->validate([...$this->whoRules(), 'what' => ['required', 'string', 'min:2', 'max:300'], 'way' => ['required', Rule::in(array_keys($rules->ways))], 'ago' => ['required', 'integer', 'min:0', "max:{$rules->number('mostAgo')}"], 'key' => ['required', 'uuid']],
            ['what.*' => 'Write in a few words why the person came.', 'way.*' => 'Choose how the person came.', 'ago.*' => 'Choose when the person came.']);

        return $this->one($book->come($said['key'], $this->who($said), trim($said['what']), $said['way'], (int) $said['ago'], $this->me($request))->id, 'The clock runs', 'Open what has to be done. The name can wait.');
    }

    /** A crew, or an ambulance that was asked for, stands at the door. */
    public function here(Request $request, ArrivalBook $book): RedirectResponse
    {
        $this->open($request);
        $said = $request->validate(['kind' => ['required', 'in:trip,ask'], 'id' => ['required', 'uuid'], 'key' => ['required', 'uuid']]);
        $a = $said['kind'] === 'trip' ? $book->fromTrip($said['id'], $said['key'], $this->me($request)) : $book->fromAsk($said['id'], $said['key'], $this->me($request));

        return $this->one($a->id, 'The clock runs', 'What the crew wrote is here already.');
    }

    public function join(Request $request, ArrivalBook $book): RedirectResponse
    {
        $this->open($request);
        $book->join($id = $this->named($request, 'arrival'), $request->validate(['id' => ['required', 'uuid']])['id'], $this->me($request));

        return $this->one($id, 'It belongs together now', 'You read here what the crew wrote.');
    }

    public function crew(Request $request, ArrivalBook $book, Looks $looks): RedirectResponse
    {
        $this->open($request);
        $me = $this->me($request);
        $book->takeCrew($id = $this->named($request, 'arrival'), (int) $request->validate(['read' => ['required', 'integer', 'min:0']])['read'], implode(', ', array_map($this->roles->title(...), $me->roles)), $looks->of($this->centre($request))->name(), $me);

        return $this->one($id, 'You have taken over', 'The crew sees your name, and its trip is closed.');
    }

    public function whoIs(Request $request, ArrivalBook $book): RedirectResponse
    {
        $this->open($request);
        $book->who($id = $this->named($request, 'arrival'), $this->who($request->validate($this->whoRules())), $this->me($request));

        return $this->one($id, 'Saved', 'If there is a file, put this page into it.');
    }

    public function file(Request $request, ArrivalBook $book): RedirectResponse
    {
        $this->open($request);
        $said = $request->validate(['number' => ['required', 'integer', 'min:1', 'max:999999999'], 'born' => ['required', 'date_format:Y-m-d']], ['number.*' => 'Type the number of the file.', 'born.*' => 'Type the birth date that stands in the file.']);
        $patient = $book->file($id = $this->named($request, 'arrival'), (int) $said['number'], $said['born'], $this->me($request));

        return $this->one($id, "It lies in the file of {$patient->first_name}", 'Look now what the file says about allergies.');
    }

    public function card(Request $request, CardDoor $door, ArrivalBook $book, TripRules $rules): RedirectResponse
    {
        $this->open($request);
        $said = $request->validate(['code' => ['required', 'string', 'max:30'], 'reason' => ['required', Rule::in(array_keys($rules->reasons))], 'words' => ['required', 'string', 'min:5', 'max:200']], ['code.*' => 'Type the 12 numbers of the card.', 'reason.*' => 'Choose why you open it.', 'words.*' => 'Write why you need it now, at least 5 letters. The patient reads it.']);
        $a = Arrival::query()->findOrFail($this->named($request, 'arrival'));
        $door->openArrived($a, $said['code'], $said['reason'], $this->plain($said['words']), $this->centre($request), $this->me($request)) && $book->looked($a, $rules->reasons[$said['reason']], $this->me($request));

        return $this->one($a->id, 'The card is open', 'For one hour, and only for you. The patient sees your name and your reason.');
    }

    public function set(Request $request, ArrivalBook $book): RedirectResponse
    {
        $this->open($request);
        $said = $request->validate(['form' => ['required', 'uuid'], 'key' => ['required', 'uuid']]);
        $book->set($id = $this->named($request, 'arrival'), $said['form'], $said['key'], $this->me($request));

        return $this->one($id, 'The set is open', 'Tap each line when it is done. The minutes count from the door.');
    }

    public function task(Request $request, ArrivalBook $book): RedirectResponse
    {
        $this->open($request);
        $said = $request->validate(['words' => ['required', 'string', 'min:2', 'max:200'], 'key' => ['required', 'uuid']], ['words.*' => 'Write what has to be done.']);
        $book->task($id = $this->named($request, 'arrival'), $this->plain($said['words']), $said['key'], $this->me($request));

        return $this->one($id, 'Written', 'It stands on the list.');
    }

    public function end(Request $request, ArrivalBook $book): RedirectResponse
    {
        $this->open($request);
        $done = $request->route('to') === 'done';
        $words = $request->validate(['words' => ['nullable', 'string', 'max:200']], ['words.*' => 'At most 200 letters.'])['words'] ?? '';
        $words = $this->plain((string) $words);
        $book->end($id = $this->named($request, 'arrival'), $this->named($request, 'arrivaltask'), $done, $words === '' ? null : $words, $this->me($request));

        return $this->one($id, $done ? 'Done' : 'It is not needed', 'It stands there with your name and the time.');
    }

    public function measured(Request $request, ArrivalBook $book, Measures $measures, TripRules $trips): RedirectResponse
    {
        $this->open($request);
        $said = $request->validate(['values' => ['required', 'array'], 'task' => ['nullable', 'uuid'], 'key' => ['required', 'uuid']], ['values.*' => 'Type at least one number.']);
        $read = $measures->read(array_intersect_key($said['values'], array_flip([...$trips->measures, 'awake'])));
        $read['errors'] === [] || throw ValidationException::withMessages(['values' => array_values($read['errors'])[0]]);
        $read['values'] === [] && throw ValidationException::withMessages(['values' => 'Type at least one number.']);
        $book->measured($id = $this->named($request, 'arrival'), $read['values'], $said['task'] ?? null, $said['key'], $this->me($request));

        return $this->one($id, 'Written', 'The numbers stand in the list and in the chart.');
    }

    public function say(Request $request, ArrivalBook $book): RedirectResponse
    {
        $this->open($request);
        $said = $request->validate(['words' => ['required', 'string', 'min:2', 'max:1000'], 'key' => ['required', 'uuid']], ['words.*' => 'Write a few words, at most 1000 letters.']);
        $book->say($id = $this->named($request, 'arrival'), trim($said['words']), $said['key'], $this->me($request));

        return $this->one($id, 'Written', 'It stands there with your name and the time.');
    }

    public function mustNot(Request $request, ArrivalBook $book): RedirectResponse
    {
        $this->open($request);
        $said = $request->validate(['words' => ['required', 'string', 'min:2', 'max:1000'], 'from' => ['required', 'in:card,told'], 'key' => ['required', 'uuid']], ['words.*' => 'Write what this person must not get.']);
        $book->mustNot($id = $this->named($request, 'arrival'), $this->plain($said['words']), $said['from'], $said['key'], $this->me($request));

        return $this->one($id, 'It stands on top now', 'Everybody who looks after this patient reads it. Say it aloud too.');
    }

    public function notSo(Request $request, ArrivalBook $book): RedirectResponse
    {
        $this->open($request);
        $why = $request->validate(['why' => ['required', 'string', 'min:3', 'max:200']], ['why.*' => 'Write why it is wrong, at least 3 letters.'])['why'];
        $book->notSo($id = $this->named($request, 'arrival'), (string) $request->route('line'), $this->plain($why), $this->me($request));

        return $this->one($id, 'It is taken away', 'The old line and your reason stay in the list.');
    }

    public function hand(Request $request, ArrivalBook $book, HourFormDesk $forms): RedirectResponse
    {
        $this->open($request);
        $form = $forms->handover();
        $said = $request->validate(['form' => ['nullable', 'uuid'], 'fields' => ['required', 'array'], 'fields.*' => ['nullable', 'string', 'max:600'], 'stays' => ['required', 'boolean'], 'goes' => [Rule::requiredIf(! $request->boolean('stays')), 'nullable', 'string', 'min:2', 'max:120'], 'key' => ['required', 'uuid']], ['fields.*' => 'At most 600 letters in each part.', 'stays.*' => 'Choose where the patient goes.', 'goes.*' => 'Write where the patient goes.']);

        if (($said['form'] ?? null) !== $form?->id) {
            throw ValidationException::withMessages(['fields' => 'The order of the handover has changed. Load the page again.']);
        }

        $body = $errors = [];

        foreach ($form->lines ?? [['key' => '1', 'words' => 'What the next person has to know', 'must' => true]] as $l) {
            $words = trim((string) ($said['fields'][$l['key']] ?? ''));
            $words === '' && $l['must'] && $errors["fields.{$l['key']}"] = 'Fill this in. If nobody knows it, write that.';
            // An empty part is said, so nobody thinks that it was forgotten on this page.
            $body[] = ['title' => $l['words'], 'words' => $words];
        }

        $errors === [] || throw ValidationException::withMessages($errors);
        $book->hand($id = $this->named($request, 'arrival'), $form?->id, $body, $request->boolean('stays') ? null : $this->plain((string) $said['goes']), $said['key'], $this->me($request));

        return $this->one($id, 'It waits for a colleague', 'Stay with the patient until somebody has taken over. Say it aloud too.');
    }

    public function back(Request $request, ArrivalBook $book): RedirectResponse
    {
        $this->open($request);
        $book->back($id = $this->named($request, 'arrival'), $this->me($request));

        return $this->one($id, 'It is taken back', 'The patient stays with you.');
    }

    public function take(Request $request, ArrivalBook $book): RedirectResponse
    {
        $this->open($request);
        $a = $book->take($this->named($request, 'arrival'), (int) $request->validate(['read' => ['required', 'integer', 'min:0']])['read'], $this->me($request));

        return $this->one($a->id, 'You have taken over', $a->state === 'on' ? 'The patient is with you now.' : 'The first hour has ended. This page can only be read.');
    }

    public function off(Request $request, ArrivalBook $book, HourRules $rules): RedirectResponse
    {
        $this->open($request);
        $said = $request->validate(['why' => ['required', Rule::in(array_keys($rules->ends))], 'words' => ['nullable', 'string', 'max:200'], 'sure' => ['boolean']], ['why.*' => 'Choose how it ended.', 'words.*' => 'At most 200 letters.']);
        $words = $this->plain($said['words'] ?? '');
        $book->off($this->named($request, 'arrival'), $said['why'], $words === '' ? null : $words, $request->boolean('sure'), $this->me($request));

        return to_route('centre.first-hour')->with('message', $this->done('It has ended', 'The page can still be read under "Before".'));
    }

    public function forms(Request $request, ArrivalPages $pages): Response
    {
        $this->mayForms($request);

        return Inertia::render('centre/HourForms', [...$this->frame($request), 'page' => $pages->formsPage($this->centre($request), $this->me($request))]);
    }

    public function write(Request $request, HourFormDesk $desk, HourRules $rules): RedirectResponse
    {
        $this->open($request, Ability::WriteHourForms);
        $set = $request->input('kind') === 'set';
        $said = $request->validate([
            'kind' => ['required', 'in:set,handover'], 'replaces' => ['nullable', 'uuid'], 'name' => [Rule::requiredIf($set), 'nullable', 'string', 'min:2', 'max:120'], 'lines' => ['required', 'array', 'min:1', 'max:'.$rules->number($set ? 'setLines' : 'handoverFields')],
            'lines.*.kind' => [Rule::requiredIf($set), 'nullable', Rule::in(array_keys($rules->kinds))], 'lines.*.words' => ['required', 'string', 'min:2', 'max:200'], 'lines.*.minutes' => ['nullable', 'integer', 'min:1', "max:{$rules->number('mostMinutes')}"], 'lines.*.help' => ['nullable', 'string', 'max:200'], 'lines.*.must' => ['boolean'],
        ], ['name.*' => 'Give it a name.', 'lines.*.words.*' => 'Write a few words, at most 200 letters.', 'lines.*.minutes.*' => "Whole minutes from 1 to {$rules->number('mostMinutes')}, or empty.", 'lines.*.kind.*' => 'Choose what it is.', 'lines.*.help.*' => 'At most 200 letters.', 'lines.max' => 'Too many lines.', 'lines.*' => 'Write at least one line.']);
        $lines = array_map(fn (array $l): array => ['kind' => $set ? (string) $l['kind'] : 'field', 'words' => $this->plain((string) $l['words']), 'minutes' => $set && isset($l['minutes']) ? (int) $l['minutes'] : null, 'help' => $set ? '' : $this->plain((string) ($l['help'] ?? '')), 'must' => ! $set && (bool) ($l['must'] ?? false)], array_values($said['lines']));
        $desk->save($set ? 'set' : 'handover', $said['replaces'] ?? null, $set ? $this->plain((string) $said['name']) : 'Order of the handover', $lines, $this->me($request));

        return $this->kept('Saved for the signature', 'A doctor who did not write it has to read and sign it.');
    }

    public function sign(Request $request, HourFormDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::SignHourForms);
        $request->validate(['read' => ['accepted']], ['read.*' => 'Read every line first, and tick it.']);
        $form = $desk->sign($this->named($request, 'hourform'), $this->me($request));

        return $this->kept("{$form->name} is signed", 'Everybody in the emergency department can use it now.');
    }

    public function formOff(Request $request, HourFormDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::WriteHourForms);
        $desk->off($this->named($request, 'hourform'), $this->me($request));

        return $this->kept('It is taken away', 'Patients who have it already keep their lines.');
    }

    /** @return array<string, list<mixed>> */
    private function whoRules(): array
    {
        return ['name' => ['nullable', 'string', 'max:100'], 'age' => ['nullable', 'string', 'max:20'], 'sex' => ['required', Rule::in(array_keys(app(TripRules::class)->sexes))]];
    }

    /**
     * @param  array<string, mixed>  $said
     * @return array{name: string, age: string, sex: string}
     */
    private function who(array $said): array
    {
        return ['name' => $this->plain((string) ($said['name'] ?? '')), 'age' => $this->plain((string) ($said['age'] ?? '')), 'sex' => (string) $said['sex']];
    }

    private function one(string $id, string $title, string $text): RedirectResponse
    {
        return to_route('centre.first-hour.one', $id)->with('message', $this->done($title, $text));
    }

    private function kept(string $title, string $text): RedirectResponse
    {
        return to_route('centre.first-hour.forms')->with('message', $this->done($title, $text));
    }

    private function plain(string $words): string
    {
        return str($words)->squish()->toString();
    }

    private function mayForms(Request $request): void
    {
        $me = $this->me($request);
        $me->may(Ability::SignHourForms) ? $this->open($request, Ability::SignHourForms) : $this->open($request, Ability::WriteHourForms);
    }

    private function open(Request $request, Ability $ability = Ability::RunFirstHour): void
    {
        $this->allow($request, $ability);
        abort_unless(app(ArrivalBook::class)->on($this->centre($request)), 404);
    }
}
