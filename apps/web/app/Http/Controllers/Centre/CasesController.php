<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Access\Ability;
use App\Country\Country;
use App\Prices\Money;
use App\Wards\CaseDesk;
use App\Wards\CaseReport;
use App\Wards\PriceDesk;
use App\Wards\WardRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

/** Days that a medical aid gave, questions for more, and the costs of a stay. */
final class CasesController extends CentreController
{
    public function index(Request $request): Response
    {
        $this->open($request, Ability::AskPermissions, Ability::CountStays);

        return Inertia::render('centre/Cases', [...$this->frame($request), 'board' => app(CaseReport::class)->board($this->centre($request), $this->me($request))]);
    }

    public function show(Request $request): Response
    {
        $this->open($request, Ability::AskPermissions, Ability::CountStays);

        return Inertia::render('centre/Case', [...$this->frame($request), 'file' => app(CaseReport::class)->file($this->named($request, 'stay'), $this->centre($request), $this->me($request))]);
    }

    public function ask(Request $request, WardRules $rules): RedirectResponse
    {
        $this->open($request, Ability::AskPermissions);
        $said = $request->validate(['way' => ['required', Rule::in(array_keys($rules->askWays))], 'until' => ['required', 'date_format:Y-m-d'], 'who' => ['nullable', 'string', 'max:80'], 'number' => ['nullable', 'string', 'max:40'], 'words' => ['required', 'string', 'min:3', 'max:500'], 'key' => ['required', 'uuid']],
            ['way.*' => 'Choose how you asked.', 'until.*' => 'Choose until which day you asked.', 'words.*' => 'Write in 3 to 500 letters why more days are needed.', 'who.*' => 'At most 80 letters.', 'number.*' => 'At most 40 letters.']);
        app(CaseDesk::class)->ask($this->named($request, 'stay'), ['way' => $said['way'], 'until' => $said['until'], 'who' => $this->plain($said['who'] ?? null), 'number' => $this->plain($said['number'] ?? null), 'words' => (string) $this->plain($said['words']), 'key' => $said['key']], $this->country($request), $this->me($request));

        return $this->back($request, 'Written down', 'The program sends nothing. You have asked the medical aid yourself.');
    }

    public function answer(Request $request): RedirectResponse
    {
        $this->open($request, Ability::AskPermissions);
        $said = $request->validate([
            'state' => ['required', Rule::in(['yes', 'part', 'no'])], 'until' => ['nullable', 'date_format:Y-m-d'], 'days' => ['nullable', 'integer', 'between:1,365'], 'number' => ['nullable', 'string', 'max:40'], 'who' => ['nullable', 'string', 'max:80'], 'words' => ['nullable', 'string', 'max:500'], 'place' => ['nullable', 'string', 'max:80'],
            'next' => ['nullable', 'string', 'max:300'], 'nextDay' => ['nullable', 'date_format:Y-m-d'], 'key' => ['required', 'uuid'],
        ], ['state.*' => 'Choose what the medical aid said.', 'until.*' => 'Choose a day.', 'days.*' => 'Write 1 to 365 days, or leave it empty.', 'words.*' => 'At most 500 letters.', 'next.*' => 'At most 300 letters.', 'nextDay.*' => 'Choose a day.', 'place.*' => 'At most 80 letters.', 'number.*' => 'At most 40 letters.', 'who.*' => 'At most 80 letters.']);
        app(CaseDesk::class)->answer($this->named($request, 'stay'), $this->named($request, 'caseask'), [
            'state' => $said['state'], 'until' => $said['until'] ?? null, 'days' => isset($said['days']) ? (int) $said['days'] : null, 'number' => $this->plain($said['number'] ?? null), 'who' => $this->plain($said['who'] ?? null), 'words' => $this->plain($said['words'] ?? null), 'place' => $this->plain($said['place'] ?? null),
            'next' => $this->plain($said['next'] ?? null), 'nextDay' => $said['nextDay'] ?? null, 'key' => $said['key'],
        ], $this->me($request));

        return $this->back($request, 'Written down', $said['state'] === 'no' ? 'The patient stays as long as the doctors say. Talk with the patient about the money today.' : 'The new days count from now on.');
    }

    public function off(Request $request): RedirectResponse
    {
        $this->open($request, Ability::AskPermissions);
        $why = $request->validate(['why' => ['required', 'string', 'min:3', 'max:200']], ['why.*' => 'Write why nobody needs an answer any more.'])['why'];
        app(CaseDesk::class)->off($this->named($request, 'stay'), $this->named($request, 'caseask'), (string) $this->plain($why), $this->me($request));

        return $this->back($request, 'Taken back', 'The question stays written down.');
    }

    public function need(Request $request): RedirectResponse
    {
        $this->open($request, Ability::AskPermissions);
        $said = $request->validate(['doctor' => ['required', 'uuid'], 'words' => ['required', 'string', 'min:3', 'max:160'], 'due' => ['required', 'date_format:Y-m-d'], 'key' => ['required', 'uuid']], ['doctor.*' => 'Choose a doctor.', 'words.*' => 'Write in 3 to 160 letters what you need.', 'due.*' => 'Choose a day.']);
        app(CaseDesk::class)->need($this->named($request, 'stay'), $said['doctor'], (string) $this->plain($said['words']), $said['due'], $said['key'], $this->centre($request), $this->me($request));

        return $this->back($request, 'The doctor is asked', 'It stands under Follow-up, with your name. The answer comes back here.');
    }

    public function paper(Request $request): RedirectResponse
    {
        $this->open($request, Ability::AskPermissions);
        $said = $request->validate(['ticked' => ['required', 'array', 'min:1', 'max:60'], 'ticked.*' => ['string', 'max:60'], 'words' => ['nullable', 'string', 'max:1000'], 'may' => ['accepted'], 'key' => ['required', 'uuid']], ['ticked.*' => 'Tick at least one line.', 'words.*' => 'At most 1000 letters.', 'may.*' => 'Look first: may the medical aid read this?']);
        $lines = app(CaseReport::class)->ticked($this->named($request, 'stay'), array_values($said['ticked']), (string) $this->plain($said['words'] ?? null), $this->centre($request), $this->me($request));
        $lines === [] && throw ValidationException::withMessages(['ticked' => 'Tick at least one line.']);
        $made = app(CaseDesk::class)->paper($this->named($request, 'stay'), $lines, $said['key'], $this->me($request));

        return to_route('centre.casepaper', [$this->named($request, 'stay'), $made->id]);
    }

    public function showPaper(Request $request): Response
    {
        $this->open($request, Ability::AskPermissions);

        return Inertia::render('centre/CasePaper', ['paper' => app(CaseReport::class)->paper($this->named($request, 'stay'), $this->named($request, 'casepaper'), $this->centre($request), $this->me($request))]);
    }

    public function count(Request $request): RedirectResponse
    {
        $this->open($request, Ability::CountStays);
        $many = ['integer', 'min:0', 'max:100000'];
        $said = $request->validate([
            'list' => ['required', 'uuid'], 'end' => ['nullable', 'date_format:Y-m-d'], 'now' => ['required', 'array', 'min:1', 'max:100'], 'now.*' => $many, 'then' => ['present', 'array', 'max:100'], 'then.*' => $many, 'least' => ['required', 'string', 'max:15'], 'most' => ['required', 'string', 'max:15'], 'words' => ['nullable', 'string', 'max:300'], 'key' => ['required', 'uuid'],
        ], ['list.*' => 'Choose a price list.', 'end.*' => 'Choose a day, or leave it empty.', 'now.*' => 'Write whole numbers.', 'then.*' => 'Write whole numbers.', 'least.*' => 'Write what the patient pays at least. 0 is fine.', 'most.*' => 'Write what the patient pays at most.', 'words.*' => 'At most 300 letters.']);
        array_all([...array_keys($said['now']), ...array_keys($said['then'])], fn (int|string $k): bool => str((string) $k)->isUuid()) || abort(404);
        app(CaseDesk::class)->count($this->named($request, 'stay'), ['list' => $said['list'], 'end' => $said['end'] ?? null, 'now' => array_map(intval(...), $said['now']), 'then' => array_map(intval(...), $said['then']), 'least' => $this->money('least', $said['least']), 'most' => $this->money('most', $said['most']), 'words' => $this->plain($said['words'] ?? null), 'key' => $said['key']], $this->centre($request), $this->me($request));

        return $this->back($request, 'The patient can see it now', 'As an estimate, never as a promise. Talk about it too.');
    }

    public function costPaper(Request $request): Response
    {
        $this->open($request, Ability::CountStays);
        abort_unless(app(PriceDesk::class)->on($this->centre($request)), 404);

        return Inertia::render('centre/CaseCosts', ['paper' => app(CaseReport::class)->costPaper($this->named($request, 'stay'), $this->named($request, 'casecount'), $this->centre($request), $this->me($request))]);
    }

    public function talk(Request $request): RedirectResponse
    {
        $this->open($request, Ability::AskPermissions, Ability::CountStays);
        $said = $request->validate(['who' => ['required', 'string', 'min:2', 'max:80'], 'words' => ['required', 'string', 'min:3', 'max:500'], 'key' => ['required', 'uuid']], ['who.*' => 'Write with whom you talked.', 'words.*' => 'Write in 3 to 500 letters what was said.']);
        app(CaseDesk::class)->talk($this->named($request, 'stay'), (string) $this->plain($said['who']), (string) $this->plain($said['words']), $said['key'], $this->me($request));

        return $this->back($request, 'The talk is written down', 'With your name and the time.');
    }

    private function money(string $field, string $typed): int
    {
        if (preg_match('/^0+([.,]0+)?$/', trim($typed)) === 1) {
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
        return str($typed ?? '')->squish()->toString() ?: null;
    }

    private function back(Request $request, string $title, string $text): RedirectResponse
    {
        return to_route('centre.case', $this->named($request, 'stay'))->with('message', $this->done($title, $text));
    }

    private function country(Request $request): Country
    {
        return Country::of($this->centre($request)->country);
    }

    private function open(Request $request, Ability ...$one): void
    {
        abort_unless(app(CaseDesk::class)->on($this->centre($request)), 404);
        abort_unless(array_any($one, fn (Ability $a): bool => $this->me($request)->may($a)), 403);
    }
}
