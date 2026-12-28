<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Access\Ability;
use App\Bills\PayWay;
use App\Country\Country;
use App\Prices\Money;
use App\Wards\AdmissionDesk;
use App\Wards\AdmissionReport;
use App\Wards\DepositDesk;
use App\Wards\ValuableDesk;
use App\Wards\WardRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

/** The admissions desk: permission, deposit, who this is, the band, and things that are kept. */
final class AdmissionController extends CentreController
{
    public function index(Request $request): Response
    {
        $this->open($request, Ability::SeeStays);

        return Inertia::render('centre/Admissions', [...$this->frame($request), 'board' => app(AdmissionReport::class)->board($this->centre($request), $this->me($request))]);
    }

    /** From a planned day, or from a stay. */
    public function start(Request $request): RedirectResponse
    {
        $this->open($request, Ability::SeeStays);
        $said = $request->validate(['plan' => ['required_without:stay', 'nullable', 'uuid'], 'stay' => ['required_without:plan', 'nullable', 'uuid']]);

        return to_route('centre.admission', app(AdmissionDesk::class)->open($said['plan'] ?? null, $said['stay'] ?? null)->id);
    }

    /** The code of a band, typed or scanned. By POST, so it stands in no history. */
    public function find(Request $request): RedirectResponse
    {
        $this->open($request, Ability::SeeStays);
        $code = (string) $request->validate(['code' => ['required', 'string', 'max:40']], ['code.*' => 'Scan the band, or type its ten numbers.'])['code'];

        $found = app(AdmissionDesk::class)->find($code, $this->me($request));

        return $found === null ? $this->stop('This is an old band', 'There is a newer one for the same person. Take the old one off, and look who this is once more.') : to_route('centre.admission', $found->id);
    }

    public function show(Request $request): Response
    {
        $this->open($request, Ability::SeeStays);

        return Inertia::render('centre/Admission', [...$this->frame($request), 'admission' => app(AdmissionReport::class)->file($this->named($request, 'admission'), $this->centre($request), $this->me($request))]);
    }

    public function permission(Request $request, WardRules $rules): RedirectResponse
    {
        $this->open($request, Ability::AskPermissions);
        $said = $request->validate([
            'state' => ['required', Rule::in(array_keys($rules->permissions))], 'number' => ['nullable', 'string', 'max:40'], 'until' => ['nullable', 'date_format:Y-m-d'], 'days' => ['nullable', 'integer', 'between:1,365'], 'who' => ['nullable', 'string', 'max:80'], 'words' => ['nullable', 'string', 'max:500'], 'key' => ['required', 'uuid'],
        ], ['state.*' => 'Choose what the medical aid said.', 'until.*' => 'Write a date, or leave it empty.', 'days.*' => 'Write a number of days, or leave it empty.']);
        app(AdmissionDesk::class)->permission($this->named($request, 'admission'), ['state' => $said['state'], 'number' => $this->plain($said['number'] ?? null), 'until' => $said['until'] ?? null, 'days' => isset($said['days']) ? (int) $said['days'] : null, 'who' => $this->plain($said['who'] ?? null), 'words' => $this->plain($said['words'] ?? null)], $said['key'], $this->me($request));

        return $this->back($request, 'Written down', $said['state'] === 'no' ? 'Tell the patient before anything costs money. An emergency never waits for this.' : 'It stands there with your name.');
    }

    public function ask(Request $request): RedirectResponse
    {
        $this->open($request, Ability::TakeDeposits);
        $said = $request->validate(['cents' => ['required', 'string', 'max:15'], 'words' => ['nullable', 'string', 'max:200']], ['cents.*' => 'Write an amount. 0 when none is asked.']);
        app(DepositDesk::class)->ask($this->named($request, 'admission'), $this->money('cents', $said['cents'], true), $this->plain($said['words'] ?? null), $this->country($request), $this->me($request));

        return $this->back($request, 'Written down', 'The patient sees it under "Your stay". Nobody is sent away because of it.');
    }

    public function receive(Request $request): RedirectResponse
    {
        $this->open($request, Ability::TakeDeposits);
        $said = $this->payment($request);
        app(DepositDesk::class)->receive($this->named($request, 'admission'), PayWay::from($said['way']), $this->money('amount', $said['amount']), $said['key'], $this->country($request), $this->me($request));

        return $this->back($request, 'The deposit is written down', 'Print the paper, and give it to the patient.');
    }

    public function giveBack(Request $request): RedirectResponse
    {
        $this->open($request, Ability::TakeDeposits);
        $said = $this->payment($request, ['why' => ['required', 'string', 'min:3', 'max:200']]);
        app(DepositDesk::class)->giveBack($this->named($request, 'admission'), PayWay::from($said['way']), $this->money('amount', $said['amount']), (string) $this->plain($said['why']), $said['key'], $this->country($request), $this->me($request));

        return $this->back($request, 'Written down', 'Now give the money back the way it came.');
    }

    public function toBill(Request $request): RedirectResponse
    {
        $this->open($request, Ability::MakeBills);
        $said = $request->validate(['bill' => ['required', 'uuid'], 'key' => ['required', 'uuid']], ['bill.*' => 'Choose the bill.']);
        $cents = app(DepositDesk::class)->toBill($this->named($request, 'admission'), $said['bill'], $said['key'], $this->country($request), $this->me($request));

        return $this->back($request, 'The deposit pays the bill', Money::text($cents, $this->country($request)->sign).' went to the bill.');
    }

    public function band(Request $request, WardRules $rules): RedirectResponse
    {
        $this->open($request, Ability::AdmitPeople);
        $said = $request->validate([
            'unknown' => ['required', 'boolean'], 'name' => ['required', 'boolean'], 'born' => ['nullable', 'date_format:Y-m-d'], 'document' => ['nullable', Rule::in(array_keys($rules->documents))], 'told' => ['required', Rule::in(['patient', 'other', 'nobody'])], 'words' => ['nullable', 'string', 'max:200'], 'why' => ['nullable', 'string', 'max:200'], 'key' => ['required', 'uuid'],
        ], ['born.*' => 'Write the birth date as the person says it.', 'told.*' => 'Choose who told you.']);
        $band = app(AdmissionDesk::class)->band($this->named($request, 'admission'), ['unknown' => (bool) $said['unknown'], 'name' => (bool) $said['name'], 'born' => $said['born'] ?? null, 'document' => $said['document'] ?? null, 'told' => $said['told'], 'words' => $this->plain($said['words'] ?? null), 'why' => $this->plain($said['why'] ?? null)], $said['key'], $this->me($request));

        if ($band === null) {
            return $this->stop('This is not the birth date in the file', 'No band was made. Look again: is this the right person, and the right file?');
        }

        return to_route('centre.admission.band', $this->named($request, 'admission'))->with('message', $this->done('The band is ready', 'Print it, read it aloud, and put it on.'));
    }

    public function bandPaper(Request $request): Response
    {
        $this->open($request, Ability::SeeStays);

        return Inertia::render('centre/BandPaper', ['band' => app(AdmissionReport::class)->band($this->named($request, 'admission'), $this->centre($request))]);
    }

    public function keep(Request $request, WardRules $rules): RedirectResponse
    {
        $this->open($request, Ability::AdmitPeople);
        $said = $request->validate(['things' => ['required', 'array', 'min:1', "max:{$rules->mostValuables}"], 'things.*' => ['required', 'string', 'min:2', 'max:200'], 'kept' => ['required', 'string', 'min:2', 'max:100'], 'witness' => ['required', 'string', 'max:40']], ['things.*' => 'Write each thing on a line of its own, how it looks.', 'kept.*' => 'Write where the things lie.', 'witness.*' => 'Choose who saw it with you.']);
        app(ValuableDesk::class)->take($this->named($request, 'admission'), array_values(array_map(fn (string $t): string => (string) $this->plain($t), $said['things'])), (string) $this->plain($said['kept']), $this->witness($said['witness']), $this->me($request));

        return $this->back($request, 'The things are on the list', 'Print the paper. The patient and both of you sign it.');
    }

    public function returned(Request $request): RedirectResponse
    {
        $this->open($request, Ability::AdmitPeople);
        $said = $request->validate(['things' => ['required', 'array', 'min:1', 'max:60'], 'things.*' => ['uuid'], 'other' => ['nullable', 'string', 'min:3', 'max:100'], 'witness' => ['required', 'string', 'max:40']], ['things.*' => 'Choose what goes back.', 'other.*' => 'Write the name, and how you know this person.', 'witness.*' => 'Choose who saw it with you.']);
        $witness = $this->witness($said['witness']);
        $witness === null && isset($said['other']) && throw ValidationException::withMessages(['witness' => 'The patient does not take it, so somebody of the hospital has to see it with you.']);
        app(ValuableDesk::class)->giveBack($this->named($request, 'admission'), array_values($said['things']), $this->plain($said['other'] ?? null) ?? 'The patient', $witness, $this->me($request));

        return $this->back($request, 'It went back', 'It stands there with your names.');
    }

    public function moveThing(Request $request): RedirectResponse
    {
        $this->open($request, Ability::AdmitPeople);
        $said = $request->validate(['thing' => ['required', 'uuid'], 'kept' => ['required', 'string', 'min:2', 'max:100']], ['kept.*' => 'Write where it lies now.']);
        app(ValuableDesk::class)->move($this->named($request, 'admission'), $said['thing'], (string) $this->plain($said['kept']), $this->me($request));

        return $this->back($request, 'Written down', 'The old place stays in the history.');
    }

    public function paper(Request $request): Response
    {
        $this->open($request, Ability::SeeStays);

        return Inertia::render('centre/AdmissionPaper', ['paper' => app(AdmissionReport::class)->paper($this->named($request, 'admission'), $this->centre($request), $this->me($request))]);
    }

    /** "patient" or a person of the team. */
    private function witness(string $said): ?string
    {
        return $said === 'patient' ? null : (str($said)->isUuid() ? $said : throw ValidationException::withMessages(['witness' => 'Choose who saw it with you.']));
    }

    /**
     * @param  array<string, list<string>>  $more
     * @return array<string, string>
     */
    private function payment(Request $request, array $more = []): array
    {
        return $request->validate(['amount' => ['required', 'string', 'max:15'], 'way' => ['required', Rule::in(array_column(DepositDesk::WAYS, 'value'))], 'key' => ['required', 'uuid'], ...$more], ['amount.*' => 'Type an amount.', 'way.*' => 'Choose cash, card or bank transfer.', 'why.*' => 'Write why it goes back.']);
    }

    private function money(string $field, string $typed, bool $zero = false): int
    {
        if ($zero && preg_match('/^0+([.,]0+)?$/', trim($typed)) === 1) {
            return 0;
        }

        try {
            return Money::parse(trim($typed));
        } catch (InvalidArgumentException) {
            throw ValidationException::withMessages([$field => 'Write an amount, like 1500 or 1500,50.']);
        }
    }

    private function plain(?string $typed): ?string
    {
        $text = str($typed ?? '')->squish()->toString();

        return $text === '' ? null : $text;
    }

    private function back(Request $request, string $title, string $text): RedirectResponse
    {
        return to_route('centre.admission', $this->named($request, 'admission'))->with('message', $this->done($title, $text));
    }

    /** Not an exception: what was written down about it has to stay. */
    private function stop(string $title, string $text): RedirectResponse
    {
        return back()->with('message', ['kind' => 'stopped', 'title' => $title, 'text' => $text]);
    }

    private function country(Request $request): Country
    {
        return Country::of($this->centre($request)->country);
    }

    private function open(Request $request, Ability $ability): void
    {
        $this->allow($request, $ability);
        abort_unless(app(AdmissionDesk::class)->on($this->centre($request)), 404);
    }
}
