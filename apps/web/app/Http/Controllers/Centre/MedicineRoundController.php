<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Access\Ability;
use App\MedicineRound\GiveDesk;
use App\MedicineRound\GivingPages;
use App\Updates\Updates;
use App\WardEase\NextPerson;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** The medicine round: what is due, and what a patient got, refused or did not get. Website and care app. */
final class MedicineRoundController extends CentreController
{
    public const array WHY = ['away', 'sick', 'none', 'mouth', 'doctor', 'other'];

    public function index(Request $request): Response|JsonResponse
    {
        $this->open($request, Ability::SeeMedicineRound);
        $page = app(GivingPages::class)->board($this->centre($request), $this->me($request));

        return $this->app($request) ? response()->json(['page' => $page]) : Inertia::render('centre/MedicineRound', [...$this->frame($request), 'round' => $page]);
    }

    public function stay(Request $request): Response|JsonResponse
    {
        return $this->one($request, 'GiveMedicines');
    }

    public function paper(Request $request): Response|JsonResponse
    {
        return $this->one($request, 'GivePaper');
    }

    public function write(Request $request, GiveDesk $desk): RedirectResponse|JsonResponse
    {
        $this->open($request, Ability::GiveMedicines);
        $said = $request->validate([
            'medicine' => ['required', 'uuid'], 'due' => ['nullable', 'date_format:Y-m-d\TH:i'], 'kind' => ['required', Rule::in(['given', 'refused', 'not', 'later'])], 'why' => ['nullable', 'required_if:kind,not', Rule::in(self::WHY)],
            'words' => ['nullable', 'string', 'max:300', Rule::requiredIf(fn (): bool => $request->input('kind') === 'later' || ($request->input('kind') === 'not' && in_array($request->input('why'), ['doctor', 'other'], true)))],
            'amount' => ['nullable', 'string', 'max:100'], 'at' => ['nullable', 'date_format:Y-m-d\TH:i'], 'reasons' => ['nullable', 'array:allergy,mouth,early,after,scan'], 'reasons.*' => ['nullable', 'string', 'max:300'],
            'band' => ['nullable', 'uuid'], 'box' => ['nullable', 'uuid'], 'cupboard' => ['nullable', 'uuid', 'required_with:stock'], 'stock' => ['nullable', 'uuid'], 'pieces' => ['nullable', 'integer', 'min:1', 'max:1000', 'required_with:stock'], 'key' => ['required', 'uuid'],
        ], ['kind.*' => 'Choose what happened.', 'why.*' => 'Choose why it was not given.', 'words.*' => 'Write a few words, at most 300 letters.', 'amount.*' => 'At most 100 letters.', 'at.*' => 'Write day and time.', 'reasons.*' => 'At most 300 letters.', 'pieces.*' => 'Write how many you take out, as a whole number.', 'cupboard.*' => 'Choose a cupboard.']);
        $give = $desk->write($this->named($request, 'stay'), ['medicine' => $said['medicine'], 'due' => $said['due'] ?? null, 'kind' => $said['kind'], 'why' => $said['why'] ?? null, 'words' => $this->plain($said['words'] ?? null), 'amount' => $said['kind'] === 'given' ? $this->plain($said['amount'] ?? null) : null, 'at' => $said['at'] ?? null,
            'reasons' => array_map(fn (mixed $w): string => (string) $this->plain((string) $w), $said['reasons'] ?? []), 'band' => $said['band'] ?? null, 'box' => $said['box'] ?? null, 'cupboard' => $said['cupboard'] ?? null, 'stock' => $said['stock'] ?? null, 'pieces' => isset($said['pieces']) ? (int) $said['pieces'] : null, 'key' => $said['key']], $this->centre($request), $this->me($request));

        return match (true) {
            $give->kind === 'given' && $give->done_at === null => $this->to($request, 'It is prepared', 'Do not give it yet. A second person looks first.'), $give->kind === 'given' => $this->to($request, 'Written down: given', 'With your name and the time.'),
            $give->kind === 'refused' => $this->to($request, 'Written down: refused', 'Tell the doctor, if this medicine is important.'), $give->kind === 'not' => $this->to($request, 'Written down: not given', 'With your reason.'), default => $this->to($request, 'It stays on the list', 'Somebody has to come back for it.'),
        };
    }

    public function step(Request $request, GiveDesk $desk): RedirectResponse|JsonResponse
    {
        $this->open($request, Ability::GiveMedicines);
        [$stay, $id, $me] = [$this->named($request, 'stay'), $this->named($request, 'medicinegive'), $this->me($request)];

        if ($request->route('step') === 'second') {
            $desk->second($stay, $id, $me);

            return $this->to($request, 'You have looked at it', 'Now it can be given.');
        }

        if ($request->route('step') === 'done') {
            $desk->finish($stay, $id, $request->validate(['alone' => ['nullable', 'string', 'max:300']], ['alone.*' => 'At most 300 letters.'])['alone'] ?? null, $me);

            return $this->to($request, 'Written down: given', 'With your name and the time.');
        }

        $words = $request->validate(['words' => ['required', 'string', 'min:3', 'max:300']], ['words.*' => 'Write why, 3 to 300 letters.'])['words'];
        $desk->undo($stay, $id, (string) $this->plain($words), $me);

        return $this->to($request, 'Taken back', 'The old line stays readable. The time is open again.');
    }

    public function rules(Request $request): Response
    {
        $this->open($request, Ability::SeeMedicineRound);

        return Inertia::render('centre/MedicineRoundRule', [...$this->frame($request), 'page' => app(GivingPages::class)->rules($this->centre($request), $this->me($request))]);
    }

    public function saveRule(Request $request, GiveDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::WriteRoundRule);
        $minutes = ['nullable', 'integer', 'min:1', 'max:1440'];
        $said = $request->validate(['source' => ['required', 'string', 'min:3', 'max:300'], 'early' => $minutes, 'late' => $minutes, 'missed' => $minutes, 'schedules' => ['present', 'array', 'max:9'], 'schedules.*' => [Rule::in(['0', '1', '2', '3', '4', '5', '6'])], 'words' => ['nullable', 'string', 'max:600'], 'key' => ['required', 'uuid']],
            ['source.*' => 'Write where this rule stands in your hospital, 3 to 300 letters.', 'early.*' => 'Minutes, 1 to 1440, or leave it empty.', 'late.*' => 'Minutes, 1 to 1440, or leave it empty.', 'missed.*' => 'Minutes, 1 to 1440, or leave it empty.', 'schedules.*' => 'Choose from the list.', 'words.*' => 'At most 600 letters.']);
        $number = fn (string $k): ?int => isset($said[$k]) ? (int) $said[$k] : null;
        $words = array_values(array_unique(array_filter(array_map(fn (string $w): string => mb_strtolower(trim($w)), explode(',', $said['words'] ?? '')), fn (string $w): bool => mb_strlen($w) >= 3)));
        $desk->rule(['source' => (string) $this->plain($said['source']), 'early' => $number('early'), 'late' => $number('late'), 'missed' => $number('missed'), 'schedules' => array_values(array_unique(array_map(strval(...), $said['schedules']))), 'words' => $words, 'key' => $said['key']], $this->me($request));

        return $this->toRules('Written down', 'It counts when a second person has signed it.');
    }

    public function ruleStep(Request $request, GiveDesk $desk): RedirectResponse
    {
        $sign = $request->route('step') === 'sign';
        $this->open($request, $sign && $this->me($request)->may(Ability::OrderStayMedicines) ? Ability::OrderStayMedicines : Ability::WriteRoundRule);
        $sign ? $desk->sign($this->named($request, 'roundrule'), $this->me($request)) : $desk->ruleOff($this->named($request, 'roundrule'), $this->me($request));

        return $sign ? $this->toRules('Signed', 'It counts from now on.') : $this->toRules('Taken away', 'It does not count any more.');
    }

    private function one(Request $request, string $component): Response|JsonResponse
    {
        $this->open($request, Ability::SeeMedicineRound);
        $page = app(GivingPages::class)->stay($this->named($request, 'stay'), $this->centre($request), $this->me($request));
        $page['next'] = $component === 'GiveMedicines' && app(Updates::class)->has(NextPerson::UPDATE, $this->centre($request)) ? app(GivingPages::class)->next($page['id'], $this->centre($request), $this->me($request)) : null;

        return $this->app($request) ? response()->json(['page' => $page]) : Inertia::render("centre/{$component}", [...$this->frame($request), 'sheet' => $page]);
    }

    private function toRules(string $title, string $text): RedirectResponse
    {
        return to_route('centre.medicineroundrule')->with('message', $this->done($title, $text));
    }

    private function to(Request $request, string $title, string $text): RedirectResponse|JsonResponse
    {
        if ($this->app($request)) {
            return response()->json(['message' => $this->done($title, $text)]);
        }

        return ($request->input('to') === 'round' ? to_route('centre.medicineround') : to_route('centre.give', $this->named($request, 'stay')))->with('message', $this->done($title, $text));
    }

    private function app(Request $request): bool
    {
        return $request->expectsJson() && ! $request->hasHeader('X-Inertia');
    }

    private function plain(?string $words): ?string
    {
        $plain = str($words ?? '')->squish()->toString();

        return $plain === '' ? null : $plain;
    }

    private function open(Request $request, Ability $needs): void
    {
        abort_unless(app(GiveDesk::class)->on($this->centre($request)), 404);
        $this->allow($request, $needs);
    }
}
