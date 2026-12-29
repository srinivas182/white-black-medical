<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Access\Ability;
use App\Scripts\ScriptRules;
use App\StayMedicines\CheckDesk;
use App\StayMedicines\CompareDesk;
use App\StayMedicines\MedicinePages;
use App\StayMedicines\OrderDesk;
use App\StayMedicines\RiskDesk;
use App\Wards\WardRules;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Medicines of a stay: signed by a doctor, looked at by the pharmacist, compared with the list from home. */
final class StayMedicinesController extends CentreController
{
    public function index(Request $request): Response|JsonResponse
    {
        $this->open($request, Ability::SeeStayMedicines);
        $page = app(MedicinePages::class)->board($this->centre($request), $this->me($request));

        return $this->app($request) ? response()->json(['page' => $page]) : Inertia::render('centre/WardMedicines', [...$this->frame($request), 'board' => $page]);
    }

    public function stay(Request $request): Response|JsonResponse
    {
        $this->open($request, Ability::SeeStayMedicines);
        $page = app(MedicinePages::class)->stay($this->named($request, 'stay'), $this->centre($request), $this->me($request));

        return $this->app($request) ? response()->json(['page' => $page]) : Inertia::render('centre/StayMedicines', [...$this->frame($request), 'sheet' => $page]);
    }

    public function paper(Request $request): Response
    {
        $this->open($request, Ability::SeeStayMedicines);

        return Inertia::render('centre/MedicinePaper', [...$this->frame($request), 'sheet' => app(MedicinePages::class)->stay($this->named($request, 'stay'), $this->centre($request), $this->me($request))]);
    }

    /** Answers without leaving the page: a warning must not empty the form. */
    public function sign(Request $request, OrderDesk $desk, WardRules $rules, ScriptRules $words): JsonResponse
    {
        $this->open($request, Ability::OrderStayMedicines);
        $said = $request->validate([
            'lines' => ['required', 'array', 'list', 'min:1', "max:{$rules->medicine['mostLines']}"], 'lines.*' => ['array'], 'replaces' => ['nullable', 'uuid'],
            'lines.*.name' => ['required', 'string', 'min:2', 'max:80'], 'lines.*.strength' => ['required', 'string', 'max:40'], 'lines.*.form' => ['required', Rule::in($words->keys('forms'))], 'lines.*.amount' => ['required', 'string', 'max:60'], 'lines.*.spelled' => ['nullable', 'string', 'max:80'],
            'lines.*.way' => ['required', Rule::in(array_keys($rules->medicine['ways']))], 'lines.*.schedule' => ['required', Rule::in($words->keys('schedules'))], 'lines.*.kind' => ['required', Rule::in(['times', 'once', 'need'])], 'lines.*.at' => ['nullable', 'array', 'list', "max:{$rules->medicine['mostTimes']}"], 'lines.*.at.*' => ['date_format:H:i'],
            'lines.*.why' => ['nullable', 'string', 'max:120'], 'lines.*.most' => ['nullable', 'integer', 'between:1,24'], 'lines.*.gap' => ['nullable', 'integer', 'between:1,24'], 'lines.*.from' => ['required', 'date_format:Y-m-d'], 'lines.*.until' => ['nullable', 'date_format:Y-m-d'], 'lines.*.words' => ['nullable', 'string', 'max:200'],
            'allergies' => ['required', 'string', 'min:2', 'max:500'], 'way' => ['required', Rule::in(['paper', 'service'])], 'pin' => ['nullable', 'required_if:way,service', 'string', 'max:40'], 'reasons' => ['nullable', 'array', 'max:40'], 'reasons.*' => ['nullable', 'string', 'max:200'], 'sure' => ['accepted'], 'key' => ['required', 'uuid'],
        ], [
            'lines.required' => 'Add a medicine.', 'lines.max' => "At most {$rules->medicine['mostLines']} medicines with one signature.", 'lines.*.name.*' => 'Type the name of the medicine.', 'lines.*.strength.*' => 'Type the strength, for example 500 mg.', 'lines.*.form.*' => 'Choose what it is.', 'lines.*.amount.*' => 'Type how much each time, for example 1 tablet.', 'lines.*.spelled.*' => 'At most 80 letters.',
            'lines.*.way.*' => 'Choose how it is given.', 'lines.*.schedule.*' => 'Choose the schedule. It stands on the box as S1 to S6.', 'lines.*.kind.*' => 'Choose when it is given.', 'lines.*.at.*' => 'Write times like 08:00, at most 8.', 'lines.*.at.*.*' => 'Write times like 08:00.', 'lines.*.why.*' => 'At most 120 letters.', 'lines.*.most.*' => 'Write a number from 1 to 24.', 'lines.*.gap.*' => 'Write hours from 1 to 24, or leave it empty.',
            'lines.*.from.*' => 'Choose the first day.', 'lines.*.until.*' => 'Choose the last day, or leave it empty.', 'lines.*.words.*' => 'At most 200 letters.', 'allergies.*' => 'Ask about allergies, and write what you heard.', 'way.*' => 'Choose how you sign.', 'pin.*' => 'Type your PIN of the signature service.', 'sure.*' => 'Read name, birth date and each line once more, then tick the box.',
        ]);
        $lines = array_values(array_map(function (array $l): array {
            $at = array_values(array_unique($l['at'] ?? []));
            sort($at);
            $need = $l['kind'] === 'need';

            return ['details' => ['name' => $this->plain($l['name']), 'strength' => $this->plain($l['strength']), 'form' => $l['form'], 'amount' => $this->plain($l['amount']), 'spelled' => $this->plain($l['spelled'] ?? ''), 'way' => $l['way'], 'schedule' => (string) $l['schedule'],
                'hours' => ['kind' => $l['kind'], 'at' => $need ? [] : $at, 'why' => $this->plain($l['why'] ?? ''), 'most' => $need && isset($l['most']) ? (int) $l['most'] : null, 'gap' => $need && isset($l['gap']) ? (int) $l['gap'] : null], 'words' => $this->plain($l['words'] ?? '')],
                // Once means this one day.
                'from' => $l['from'], 'until' => $l['kind'] === 'once' ? $l['from'] : $l['until'] ?? null];
        }, $said['lines']));
        $signed = $desk->sign($this->named($request, 'stay'), ['lines' => $lines, 'replaces' => $said['replaces'] ?? null, 'allergies' => $this->plain($said['allergies']), 'way' => $said['way'], 'pin' => $said['pin'] ?? '', 'reasons' => array_map(strval(...), $said['reasons'] ?? []), 'key' => $said['key']], $this->centre($request), $this->me($request));

        if (is_array($signed)) {
            return response()->json(['signed' => null, 'warnings' => $signed, 'message' => ['kind' => 'stopped', 'title' => 'Look at the warnings', 'text' => 'Nothing is signed yet. Change the medicine, or write why it is right.']]);
        }

        $message = $signed->signed === 'paper' ? $this->done('Written down', 'It counts when you have printed the list and signed it by hand.') : $this->done('Signed', 'The ward sees it now, and the pharmacist looks at it.');
        // The page is loaded again after this, and says it there.
        $request->session()->flash('message', $message);

        return response()->json(['signed' => $signed->id, 'warnings' => [], 'message' => $message]);
    }

    public function stop(Request $request, OrderDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::OrderStayMedicines);
        $words = $request->validate(['words' => ['required', 'string', 'min:3', 'max:200']], ['words.*' => 'Write why, 3 to 200 letters.'])['words'];
        $desk->stop($this->named($request, 'stay'), $this->named($request, 'staymedicine'), $this->plain($words), $this->centre($request), $this->me($request));

        return $this->toStay($request, 'Stopped', 'Tell the ward too, and cross it out on the paper.');
    }

    public function say(Request $request, CheckDesk $desk): RedirectResponse|JsonResponse
    {
        $this->open($request, Ability::CheckStayMedicines);
        $said = $request->validate(['kind' => ['required', Rule::in(['fine', 'ask', 'dose', 'stop'])], 'words' => ['nullable', 'required_unless:kind,fine', 'string', 'min:3', 'max:400'], 'source' => ['nullable', 'required_if:kind,dose', 'string', 'min:3', 'max:200'], 'key' => ['required', 'uuid']],
            ['kind.*' => 'Choose what you want to say.', 'words.*' => 'Write it for the doctor, 3 to 400 letters.', 'source.*' => 'Write where this dose comes from: book, page, or rule of your hospital.']);
        $kind = $said['kind'];
        $desk->say($this->named($request, 'stay'), $this->named($request, 'staymedicine'), ['kind' => $kind, 'words' => $kind === 'fine' ? null : $this->plain($said['words'] ?? ''), 'source' => $kind === 'dose' ? $this->plain($said['source'] ?? '') : null, 'key' => $said['key']], $this->centre($request), $this->me($request));

        return $kind === 'fine' ? $this->both($request, 'Looked at', 'Your name stands beside it.') : $this->both($request, 'The doctor sees it', 'Nothing changes until a doctor answers. If it is urgent, call.');
    }

    public function answer(Request $request, CheckDesk $desk): RedirectResponse|JsonResponse
    {
        $end = $request->route('end');
        $this->open($request, $end === 'back' ? Ability::CheckStayMedicines : Ability::OrderStayMedicines);
        [$stay, $talk] = [$this->named($request, 'stay'), $this->named($request, 'medicinetalk')];

        if ($end === 'back') {
            $desk->back($stay, $talk, $this->me($request));

            return $this->both($request, 'Taken back', 'Look at the medicine once more.');
        }

        $words = $request->validate(['words' => ['required', 'string', 'min:2', 'max:400']], ['words.*' => 'Write a short answer.'])['words'];
        $desk->answer($stay, $talk, $end === 'no', $this->plain($words), $this->me($request));

        return $this->both($request, 'Answered', 'The pharmacist looks at it once more.');
    }

    public function home(Request $request, CompareDesk $desk, WardRules $rules): RedirectResponse
    {
        $this->open($request, Ability::SeeStayMedicines);
        $said = $request->validate(['name' => ['required', 'string', 'min:2', 'max:80'], 'strength' => ['nullable', 'string', 'max:40'], 'how' => ['nullable', 'string', 'max:200'], 'source' => ['required', Rule::in(array_keys($rules->medicine['sources']))], 'key' => ['required', 'uuid']],
            ['name.*' => 'Type the name, 2 to 80 letters.', 'strength.*' => 'At most 40 letters.', 'how.*' => 'At most 200 letters.', 'source.*' => 'Choose where you know it from.']);
        $desk->home($this->named($request, 'stay'), ['name' => $this->plain($said['name']), 'strength' => $this->plain($said['strength'] ?? ''), 'how' => $this->plain($said['how'] ?? ''), 'source' => $said['source'], 'key' => $said['key']], $this->me($request));

        return $this->toStay($request, 'Written down', 'It stands in the list from home.');
    }

    public function gone(Request $request, CompareDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::SeeStayMedicines);
        $words = $request->validate(['words' => ['required', 'string', 'min:3', 'max:200']], ['words.*' => 'Write why, 3 to 200 letters.'])['words'];
        $desk->gone($this->named($request, 'stay'), $this->named($request, 'homemedicine'), $this->plain($words), $this->me($request));

        return $this->toStay($request, 'Crossed out', 'It stays readable, with your name.');
    }

    public function compare(Request $request, CompareDesk $desk): RedirectResponse
    {
        $this->compares($request);
        $said = $request->validate(['phase' => ['required', Rule::in(['in', 'out'])], 'home' => ['nullable', 'uuid'], 'medicine' => ['nullable', 'uuid'], 'answer' => ['required', Rule::in(['go', 'changed', 'stopped', 'new'])], 'words' => ['nullable', 'string', 'min:3', 'max:200'], 'doctor' => ['nullable', 'uuid'], 'key' => ['required', 'uuid']],
            ['answer.*' => 'Choose what happens with it.', 'words.*' => 'Write why, 3 to 200 letters.', 'doctor.*' => 'Choose the doctor who decided this.']);
        $words = $this->plain($said['words'] ?? '');
        $desk->answer($this->named($request, 'stay'), ['phase' => $said['phase'], 'home' => $said['home'] ?? null, 'medicine' => $said['medicine'] ?? null, 'answer' => $said['answer'], 'words' => $words === '' ? null : $words, 'doctor' => $said['doctor'] ?? null, 'key' => $said['key']], $this->centre($request), $this->me($request));

        return $this->toStay($request, 'Written down', 'With the name of the doctor who decided it.');
    }

    public function finish(Request $request, CompareDesk $desk, WardRules $rules): RedirectResponse
    {
        $this->compares($request);
        $said = $request->validate(['source' => ['required', Rule::in(array_keys($rules->medicine['sources']))], 'nothing' => ['boolean'], 'key' => ['required', 'uuid']], ['source.*' => 'Choose whom or what you asked.']);
        $desk->finish($this->named($request, 'stay'), ['source' => $said['source'], 'nothing' => $request->boolean('nothing'), 'key' => $said['key']], $this->centre($request), $this->me($request));

        return $this->toStay($request, 'Both lists are compared', 'With your name and the time.');
    }

    public function release(Request $request, CompareDesk $desk): RedirectResponse
    {
        $this->compares($request);
        $said = $request->validate(['lines' => ['required', 'array', 'list', 'max:90'], 'lines.*.home' => ['nullable', 'uuid'], 'lines.*.medicine' => ['nullable', 'uuid'], 'lines.*.how' => ['nullable', 'string', 'max:200'], 'lines.*.for' => ['required', 'string', 'min:2', 'max:200'], 'lines.*.stopped' => ['boolean'], 'read' => ['accepted'], 'key' => ['required', 'uuid']],
            ['lines.*.how.*' => 'Write how to take it, for the patient.', 'lines.*.for.*' => 'Write it for the patient, 2 to 200 letters.', 'read.*' => 'Read every line once more, then tick the box.']);
        $wrong = [];

        foreach ($said['lines'] as $i => $l) {
            ! ($l['stopped'] ?? false) && mb_strlen($this->plain($l['how'] ?? '')) < 3 && $wrong["lines.{$i}.how"] = 'Write how to take it, for the patient.';
        }

        $wrong === [] || throw ValidationException::withMessages($wrong);
        $kind = $desk->release($this->named($request, 'stay'), array_values(array_map(fn (array $l): array => ['home' => $l['home'] ?? null, 'medicine' => $l['medicine'] ?? null, 'how' => $this->plain($l['how'] ?? ''), 'for' => $this->plain($l['for'])], $said['lines'])), $said['key'], $this->centre($request), $this->me($request));

        return $this->toStay($request, 'The patient can read it now', $kind === 'home' ? 'It is the list for home. Go through it together too.' : 'It is the list for the time in hospital.');
    }

    public function takeBack(Request $request, CompareDesk $desk): RedirectResponse
    {
        $this->compares($request);
        $desk->takeBack($this->named($request, 'stay'), $this->named($request, 'medicinelist'), $this->me($request));

        return $this->toStay($request, 'Taken back', 'The patient does not see it any more.');
    }

    public function risks(Request $request): Response
    {
        $this->open($request, Ability::SeeStayMedicines);

        return Inertia::render('centre/MedicinePoints', [...$this->frame($request), 'points' => app(MedicinePages::class)->risksPage($this->centre($request), $this->me($request))]);
    }

    public function saveRisk(Request $request, RiskDesk $desk, WardRules $rules): RedirectResponse
    {
        $this->open($request, Ability::WriteMedicineRisks);
        $said = $request->validate(['replaces' => ['nullable', 'uuid'], 'name' => ['required', 'string', 'min:3', 'max:120'], 'source' => ['required', 'string', 'min:3', 'max:300'], 'first' => ['required', 'integer', 'between:1,200'], 'parts' => ['required', 'array', 'list', "max:{$rules->medicine['mostParts']}"], 'parts.*.kind' => ['required', Rule::in(array_keys($rules->medicine['risks']))], 'parts.*.points' => ['required', 'integer', "between:1,{$rules->medicine['mostPoints']}"], 'parts.*.from' => ['nullable', 'integer', 'between:1,150'], 'parts.*.words' => ['nullable', 'string', 'max:600']],
            ['name.*' => 'Write a name, 3 letters or more.', 'source.*' => 'Write where the points come from: document, version, day.', 'first.*' => 'Write a number from 1 to 200.', 'parts.required' => 'Choose at least one line.', 'parts.max' => "At most {$rules->medicine['mostParts']} lines.", 'parts.*.kind.*' => 'Choose what counts.', 'parts.*.points.*' => "Write points from 1 to {$rules->medicine['mostPoints']}.", 'parts.*.from.*' => 'Write a number from 1 to 150.', 'parts.*.words.*' => 'At most 600 letters.']);
        $desk->save(['replaces' => $said['replaces'] ?? null, 'name' => $this->plain($said['name']), 'source' => $this->plain($said['source']), 'first' => (int) $said['first'], 'parts' => array_values(array_map(fn (array $p): array => ['kind' => $p['kind'], 'points' => (int) $p['points'], 'from' => isset($p['from']) ? (int) $p['from'] : null, 'words' => $p['words'] ?? ''], $said['parts']))], $this->me($request));

        return to_route('centre.medicinerisks')->with('message', $this->done('Saved', 'It counts when another person has signed it.'));
    }

    public function riskStep(Request $request, RiskDesk $desk): RedirectResponse
    {
        $id = $this->named($request, 'medicinerisk');

        if ($request->route('step') === 'off') {
            $this->open($request, Ability::WriteMedicineRisks);
            $desk->off($id, $this->me($request));

            return to_route('centre.medicinerisks')->with('message', $this->done('Taken away', 'The list shows the oldest first now.'));
        }

        $this->open($request, $this->me($request)->may(Ability::CheckStayMedicines) ? Ability::CheckStayMedicines : Ability::OrderStayMedicines);
        $said = $request->validate(['as' => ['required', 'string', 'min:3', 'max:120'], 'read' => ['accepted']], ['as.*' => 'Write what you are here, for example: head of pharmacy.', 'read.*' => 'Compare every line with the source, then tick the box.']);
        $desk->sign($id, $this->plain($said['as']), $this->me($request));

        return to_route('centre.medicinerisks')->with('message', $this->done('Signed', 'The points count from now on.'));
    }

    private function both(Request $request, string $title, string $text): RedirectResponse|JsonResponse
    {
        return $this->app($request) ? response()->json(['message' => $this->done($title, $text)]) : $this->toStay($request, $title, $text);
    }

    private function toStay(Request $request, string $title, string $text): RedirectResponse
    {
        return to_route('centre.staymedicines', $this->named($request, 'stay'))->with('message', $this->done($title, $text));
    }

    private function app(Request $request): bool
    {
        return $request->expectsJson() && ! $request->hasHeader('X-Inertia');
    }

    private function plain(string $words): string
    {
        return str($words)->squish()->toString();
    }

    private function compares(Request $request): void
    {
        $this->open($request, $this->me($request)->may(Ability::CheckStayMedicines) ? Ability::CheckStayMedicines : Ability::OrderStayMedicines);
    }

    private function open(Request $request, Ability $needs): void
    {
        abort_unless(app(OrderDesk::class)->on($this->centre($request)), 404);
        $this->allow($request, $needs);
    }
}
