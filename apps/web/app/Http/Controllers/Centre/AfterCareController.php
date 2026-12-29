<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Access\Ability;
use App\AfterCare\AfterCareDesk;
use App\AfterCare\AfterCarePages;
use App\AfterCare\AfterCareRules;
use App\AfterCare\CareFirst;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Money after an emergency: the care team writes what was done, the desk who pays. */
final class AfterCareController extends CentreController
{
    public function index(Request $request, AfterCarePages $pages): Response
    {
        $this->open($request, Ability::SeeAfterCare);

        return Inertia::render('centre/AfterCare', [...$this->frame($request), 'board' => $pages->board($this->centre($request), $this->me($request))]);
    }

    public function show(Request $request, AfterCarePages $pages): Response
    {
        $this->open($request, Ability::SeeAfterCare);

        return Inertia::render('centre/AfterCareOne', [...$this->frame($request), 'page' => $pages->one($this->named($request, 'arrival'), $this->centre($request), $this->me($request))]);
    }

    public function paper(Request $request, AfterCarePages $pages): Response
    {
        $this->open($request, Ability::SeeAfterCare);

        return Inertia::render('centre/AfterCarePaper', ['paper' => $pages->paper($this->named($request, 'arrival'), $this->centre($request))]);
    }

    public function calm(Request $request, AfterCareDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::RunFirstHour);
        $desk->calm($this->named($request, 'arrival'), $this->me($request));

        return $this->back($request, 'Written', 'The desk may speak about money from now on.');
    }

    public function services(Request $request, AfterCareDesk $desk, AfterCareRules $rules): RedirectResponse
    {
        $this->open($request, Ability::RunFirstHour);
        $said = $request->validate(['services' => ['present', 'array', "max:{$rules->number('mostServices')}"], 'services.*.id' => ['required', 'uuid', 'distinct'], 'services.*.many' => ['required', 'integer', 'min:1', 'max:99'], 'emergency' => ['required', 'boolean'], 'nothing' => ['boolean']],
            ['emergency.*' => 'Was it an emergency? Choose yes or no.', 'services.*' => 'Choose from the list, each one once.']);

        if ($said['services'] === [] && ! $request->boolean('nothing')) {
            return back()->withErrors(['services' => 'Tap what was done. If nothing was done that costs money, tick that.']);
        }

        $desk->done($this->named($request, 'arrival'), array_map(intval(...), array_column($said['services'], 'many', 'id')), $request->boolean('emergency'), $this->me($request));

        return $this->back($request, 'Written', 'The desk sees the services, and nothing about the illness.');
    }

    public function file(Request $request, AfterCareDesk $desk): RedirectResponse
    {
        $this->either($request);
        $said = $request->validate(['number' => ['required', 'integer', 'min:1', 'max:999999999'], 'born' => ['required', 'date_format:Y-m-d']], ['number.*' => 'Type the number of the file.', 'born.*' => 'Type the birth date that stands in the file.']);
        $patient = $desk->file($this->named($request, 'arrival'), (int) $said['number'], $said['born'], $this->me($request));

        return $this->back($request, "It lies in the file of {$patient->first_name}", 'Everything of the emergency came along.');
    }

    public function payer(Request $request, AfterCareDesk $desk, AfterCareRules $rules): RedirectResponse
    {
        $this->open($request, Ability::MakeBills);
        $desk->payer($this->named($request, 'arrival'), $request->validate(['payer' => ['required', Rule::in(array_keys($rules->payers))]], ['payer.*' => 'Choose who pays.'])['payer'], $this->me($request));

        return $this->back($request, 'Saved', 'The next step stands on this page.');
    }

    public function given(Request $request, AfterCareDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::MakeBills);
        $said = $request->validate(['on' => ['required', 'date_format:Y-m-d'], 'reference' => ['nullable', 'string', 'max:100']], ['on.*' => 'On which day was it handed in?', 'reference.*' => 'At most 100 letters.']);
        $desk->given($this->named($request, 'arrival'), $said['on'], $this->plain($said['reference'] ?? ''), $this->centre($request), $this->me($request));

        return $this->back($request, 'Written', 'Type a day too, on which somebody looks again.');
    }

    public function answered(Request $request, AfterCareDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::MakeBills);
        $said = $request->validate(['paid' => ['required', 'boolean'], 'words' => ['required', 'string', 'min:3', 'max:200']], ['paid.*' => 'Did they pay?', 'words.*' => 'Write what they said, at least 3 letters.']);
        $desk->answered($this->named($request, 'arrival'), $paid = $request->boolean('paid'), $this->plain($said['words']), $this->me($request));

        return $this->back($request, $paid ? 'It is paid' : 'Written', $paid ? 'The money itself stands in your bank, not here.' : 'Choose again who pays.');
    }

    public function watch(Request $request, AfterCareDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::MakeBills);
        $end = $request->boolean('end');
        $said = $request->validate(['end' => ['boolean'], 'on' => [Rule::requiredIf(! $end), 'nullable', 'date_format:Y-m-d'], 'words' => [Rule::requiredIf(! $end), 'nullable', 'string', 'min:3', 'max:200']], ['on.*' => 'Choose a day.', 'words.*' => 'Write what has to happen until then.']);
        $desk->watch($this->named($request, 'arrival'), $end ? null : (string) $said['on'], $end ? '' : $this->plain((string) $said['words']), $this->centre($request), $this->me($request));

        return $this->back($request, $end ? 'Taken away' : 'Saved', $end ? 'Nobody is reminded any more.' : 'On this day it stands on top of the list.');
    }

    public function askOff(Request $request, AfterCareDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::MakeBills);
        $desk->askOff($this->named($request, 'arrival'), $this->plain($request->validate(['why' => ['required', 'string', 'min:3', 'max:200']], ['why.*' => 'Write why, at least 3 letters. No illness.'])['why']), $this->me($request));

        return $this->back($request, 'It waits for a yes', 'Somebody else has to agree.');
    }

    public function sayOff(Request $request, AfterCareDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::CorrectBills);
        $request->validate(['yes' => ['required', 'boolean']]);
        $desk->sayOff($this->named($request, 'arrival'), $yes = $request->boolean('yes'), $this->me($request));

        return $this->back($request, $yes ? 'Nobody is charged' : 'You said no', $yes ? 'It stands there with both names.' : 'It goes on as before.');
    }

    public function tell(Request $request, AfterCareDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::MakeBills);
        $desk->tell($this->named($request, 'arrival'), $this->centre($request), $this->me($request));

        return $this->back($request, 'The message is on its way', 'It has no amount in it, and it goes out once.');
    }

    private function back(Request $request, string $title, string $text): RedirectResponse
    {
        return to_route('centre.after-care.one', $this->named($request, 'arrival'))->with('message', $this->done($title, $text));
    }

    private function plain(string $words): string
    {
        return str($words)->squish()->toString();
    }

    /** The desk or the care team: whoever hears the name first. */
    private function either(Request $request): void
    {
        $this->open($request, $this->me($request)->may(Ability::MakeBills) ? Ability::MakeBills : Ability::RunFirstHour);
    }

    private function open(Request $request, Ability $needs): void
    {
        $this->allow($request, $needs);
        abort_unless(app(CareFirst::class)->on($this->centre($request)), 404);
    }
}
