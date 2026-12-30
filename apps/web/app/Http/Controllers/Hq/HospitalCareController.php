<?php

declare(strict_types=1);

namespace App\Http\Controllers\Hq;

use App\Access\HqAbility;
use App\HospitalCare\CareRules;
use App\HospitalCare\HospitalCareDesk;
use App\HospitalCare\HospitalCarePages;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Hospitals in their first weeks: who cares, what was agreed, and who answers when. */
final class HospitalCareController extends HqController
{
    public function index(Request $request, HospitalCarePages $pages): Response
    {
        $this->allow($request, HqAbility::HandleHelp);

        return Inertia::render('hq/Hospitals', [...$this->frame($request), 'board' => $pages->board($this->me($request))]);
    }

    public function show(Request $request, HospitalCarePages $pages): Response
    {
        $this->allow($request, HqAbility::HandleHelp);

        return Inertia::render('hq/Hospital', [...$this->frame($request), 'file' => $pages->one($this->named($request, 'hospital'), $this->me($request))]);
    }

    public function care(Request $request, HospitalCareDesk $desk): RedirectResponse
    {
        $this->allow($request, HqAbility::HandleHelp);
        $said = $request->validate(['who' => ['nullable', 'uuid']], ['who.*' => 'Choose a person.']);
        $desk->care($id = $this->named($request, 'hospital'), $said['who'] ?? null, $this->me($request));

        return to_route('hq.hospital', $id)->with('message', isset($said['who']) ? $this->done('Written down', 'Tell the hospital who calls from now on.') : $this->done('The first weeks are over', 'It is off the list. Everything stays readable here.'));
    }

    public function talk(Request $request, HospitalCareDesk $desk, CareRules $rules): RedirectResponse
    {
        $this->allow($request, HqAbility::HandleHelp);
        $said = $request->validate(['words' => ['required', 'string', 'min:5', "max:{$rules->number('words')}"], 'next' => ['nullable', 'date_format:Y-m-d'], 'promises' => ['present', 'array', "max:{$rules->number('mostPromises')}"], 'promises.*.words' => ['required', 'string', 'min:3', 'max:200'], 'promises.*.who' => ['required', Rule::in(['we', 'hospital'])], 'promises.*.due' => ['required', 'date_format:Y-m-d'], 'key' => ['required', 'uuid']],
            ['words.*' => 'Write what you talked about, without a patient and without a name.', 'next.*' => 'Choose a day.', 'promises.*.words.*' => 'Write what was agreed.', 'promises.*.who.*' => 'Say who does it.', 'promises.*.due.*' => 'Choose the day.']);
        $desk->talk($this->named($request, 'hospital'), ['words' => $this->plain($said['words']), 'next' => $said['next'] ?? null, 'promises' => array_values(array_map(fn (array $p): array => ['words' => $this->plain($p['words']), 'who' => $p['who'], 'due' => $p['due']], $said['promises'])), 'key' => $said['key']], $this->me($request));

        return back()->with('message', $this->done('Written down', 'What we agreed stands on top until it is done.'));
    }

    public function finish(Request $request, HospitalCareDesk $desk): RedirectResponse
    {
        $this->allow($request, HqAbility::HandleHelp);
        $said = $request->validate(['words' => ['nullable', 'string', 'max:200']], ['words.*' => 'At most 200 letters.']);
        $desk->done($this->named($request, 'promise'), $this->plain($said['words'] ?? '') ?: null, $this->me($request));

        return back()->with('message', $this->done('Done', 'Tell the hospital.'));
    }

    public function time(Request $request, HospitalCareDesk $desk): RedirectResponse
    {
        $this->allow($request, HqAbility::HandleUpdates);
        $said = $request->validate(['days' => ['required', 'array', 'max:7'], 'days.*' => ['integer', 'between:1,7', 'distinct'], 'from' => ['required', 'date_format:H:i'], 'until' => ['required', 'date_format:H:i'], 'who' => ['required', 'uuid']], ['days.*' => 'Choose the days.', 'from.*' => 'Write the time, for example 08:00.', 'until.*' => 'Write the time, for example 17:00.', 'who.*' => 'Choose a person.']);
        $minutes = fn (string $t): int => (int) substr($t, 0, 2) * 60 + (int) substr($t, 3);
        $desk->time(array_values(array_map(intval(...), $said['days'])), $minutes($said['from']), $minutes($said['until']), $said['who'], $this->me($request));

        return to_route('hq.hospitals')->with('message', $this->done('The plan is changed', 'Look at the hours that are still empty.'));
    }

    public function timeOff(Request $request, HospitalCareDesk $desk): RedirectResponse
    {
        $this->allow($request, HqAbility::HandleUpdates);
        $desk->timeOff($this->named($request, 'supporttime'), $this->me($request));

        return to_route('hq.hospitals')->with('message', $this->done('Taken out', 'Is somebody else there in these hours?'));
    }

    private function plain(string $words): string
    {
        return str($words)->squish()->toString();
    }
}
