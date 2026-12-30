<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Access\Ability;
use App\Country\Country;
use App\Http\Requests\VitalsRequest;
use App\LastDays\WordDesk;
use App\Updates\Updates;
use App\WardEase\NextPerson;
use App\Wards\ScoreDesk;
use App\Wards\ShiftDesk;
use App\Wards\ShiftPages;
use App\Wards\WardRules;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Tasks by the hour, the chart of one person, and the warning score of the hospital. The care app uses the same steps. */
final class WardShiftController extends CentreController
{
    public function index(Request $request): Response|JsonResponse
    {
        $this->open($request, Ability::NurseWards);
        $page = app(ShiftPages::class)->board($this->centre($request), $this->me($request));

        return $this->app($request) ? response()->json(['page' => $page]) : Inertia::render('centre/WardShift', [...$this->frame($request), 'shift' => $page]);
    }

    public function chart(Request $request): Response|JsonResponse
    {
        $this->open($request, Ability::NurseWards);
        $page = app(ShiftPages::class)->chart($this->named($request, 'stay'), $this->centre($request), $this->me($request));
        $page['next'] = $this->eases($request) ? app(ShiftPages::class)->next($page['id'], $this->centre($request), $this->me($request)) : null;

        return $this->app($request) ? response()->json(['page' => $page]) : Inertia::render('centre/StayChart', [...$this->frame($request), 'chart' => $page, 'decision' => app(WordDesk::class)->on($this->centre($request)) ? app(WordDesk::class)->short($this->named($request, 'stay'), Country::of($this->centre($request)->country)) : null]);
    }

    public function measure(VitalsRequest $request, ShiftDesk $desk): RedirectResponse|JsonResponse
    {
        $this->open($request, Ability::NurseWards);
        $desk->measure($this->named($request, 'stay'), $request->values(), $request->string('note')->trim()->toString(), $request->takenAt(Country::of($this->centre($request)->country)), $request->string('key')->toString(), $this->centre($request), $this->me($request));

        return $this->back($request, 'Saved', 'With your name and the time.');
    }

    public function correct(VitalsRequest $request, ShiftDesk $desk): RedirectResponse|JsonResponse
    {
        $this->open($request, Ability::NurseWards);
        $desk->correct($this->named($request, 'stay'), $this->named($request, 'set'), $request->values(), $request->string('note')->trim()->toString(), $request->string('why')->squish()->toString(), $request->string('key')->toString(), $this->me($request));

        return $this->back($request, $request->values() === [] ? 'Taken out' : 'Corrected', 'The old line stays, crossed out.');
    }

    public function plan(Request $request, ShiftDesk $desk, WardRules $rules): RedirectResponse|JsonResponse
    {
        $this->open($request, Ability::NurseWards);
        $said = $request->validate(['kind' => ['required', Rule::in(['task', 'measure'])], 'words' => ['nullable', 'required_if:kind,task', 'string', 'min:3', 'max:200'], 'at' => ['nullable', 'date_format:Y-m-d\TH:i'], 'every' => ['nullable', 'integer', Rule::in(array_keys($rules->nurse['every']))], 'key' => ['required', 'uuid']],
            ['words.*' => 'Write what is to do, 3 to 200 letters.', 'at.*' => 'Write the day and the time.', 'every.*' => 'Choose how often.', 'kind.*' => 'Choose what it is.']);
        $desk->plan($this->named($request, 'stay'), ['kind' => $said['kind'], 'words' => $said['kind'] === 'measure' ? 'Measure' : $this->plain($said['words'] ?? ''), 'at' => isset($said['at']) ? $this->time($request, $said['at']) : null, 'every' => isset($said['every']) ? (int) $said['every'] : null, 'key' => $said['key']], $this->me($request));

        return $this->back($request, 'Planned', 'It stands on the list of the ward, with your name.');
    }

    public function later(Request $request, ShiftDesk $desk): RedirectResponse|JsonResponse
    {
        $this->open($request, Ability::NurseWards);
        $said = $request->validate(['words' => ['required', 'string', 'min:3', 'max:200'], 'at' => ['required', 'date_format:Y-m-d\TH:i'], 'key' => ['required', 'uuid']], ['words.*' => 'Write why it is not possible now.', 'at.*' => 'Choose the new time.']);
        $desk->later($this->named($request, 'stay'), $this->named($request, 'wardtask'), $this->plain($said['words']), $this->time($request, $said['at']), $said['key'], $this->me($request));

        return $this->app($request) ? response()->json(['message' => $this->done('Moved', 'Your reason stands beside it.')]) : back()->with('message', $this->done('Moved', 'Your reason stands beside it.'));
    }

    public function care(Request $request, ShiftDesk $desk): RedirectResponse|JsonResponse
    {
        $this->open($request, Ability::NurseWards);
        $said = $request->validate(['to' => ['nullable', 'uuid'], 'words' => ['nullable', 'string', 'max:500'], 'key' => ['required', 'uuid']], ['to.*' => 'Choose a colleague.', 'words.*' => 'At most 500 letters.']);
        $kind = $request->route('kind');
        in_array($kind, ['take', 'give', 'leave'], true) || abort(404);
        $desk->care($this->named($request, 'stay'), $kind, $said['to'] ?? null, $this->plain($said['words'] ?? '') ?: null, $said['key'], $this->centre($request), $this->me($request));
        [$title, $text] = ['take' => ['You look after this person now', 'Your name stands on the list.'], 'give' => ['Offered to your colleague', 'It stays with you until your colleague takes it.'], 'leave' => ['Nobody has this person now', 'It stands on top of the list of the ward.']][$kind];

        return $this->app($request) ? response()->json(['message' => $this->done($title, $text)]) : back()->with('message', $this->done($title, $text));
    }

    /** The end of a shift: everybody goes to one colleague at once, each with own words. */
    public function handOver(Request $request, ShiftDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::NurseWards);
        abort_unless($this->eases($request), 404);
        $said = $request->validate(['to' => ['required', 'uuid'], 'people' => ['required', 'array', 'min:1', 'max:60'], 'people.*.stay' => ['required', 'uuid', 'distinct'], 'people.*.words' => ['required', 'string', 'min:3', 'max:500'], 'people.*.key' => ['required', 'uuid', 'distinct']],
            ['to.*' => 'Choose a colleague.', 'people.*.words.*' => 'Write what your colleague has to know, 3 to 500 letters.', 'people.*' => 'Choose at least one person.']);
        $desk->handOver(array_values(array_map(fn (array $p): array => ['stay' => (string) $p['stay'], 'words' => $this->plain((string) $p['words']), 'key' => (string) $p['key']], $said['people'])), (string) $said['to'], $this->centre($request), $this->me($request));
        $message = $this->done('Offered to your colleague', 'Everybody stays with you until your colleague takes them, one by one.');

        return back()->with('message', $message);
    }

    public function scores(Request $request): Response
    {
        $this->open($request, Ability::NurseWards, Ability::WriteScores);

        return Inertia::render('centre/WardScores', [...$this->frame($request), 'page' => app(ShiftPages::class)->scoresPage($this->centre($request), $this->me($request))]);
    }

    public function saveScore(Request $request, ScoreDesk $desk, WardRules $rules): RedirectResponse
    {
        $this->open($request, Ability::WriteScores);
        $n = $rules->nurse;
        $said = $request->validate([
            'replaces' => ['nullable', 'uuid'], 'name' => ['required', 'string', 'min:3', 'max:120'], 'source' => ['required', 'string', 'min:3', 'max:300'], 'from' => ['required', 'integer', 'between:0,120'], 'to' => ['nullable', 'integer', 'between:0,120'], 'pregnant' => ['boolean'],
            'parts' => ['present', 'array', 'max:12'], 'parts.*' => ['array', "max:{$n['mostBands']}"], 'steps' => ['required', 'array', 'min:1', "max:{$n['mostSteps']}"], 'steps.*.from' => ['required', 'integer', 'between:0,99'], 'steps.*.one' => ['nullable', 'integer', "between:1,{$n['mostPoints']}"],
            'steps.*.again' => ['required', 'integer'], 'steps.*.call' => ['nullable', Rule::in(array_keys($rules->urgencies))], 'steps.*.words' => ['required', 'string', 'min:3', 'max:300'],
        ], ['name.*' => 'Give it a name, 3 to 120 letters.', 'source.*' => 'Write from where your hospital has these numbers.', 'from.*' => 'Write an age from 0 to 120.', 'to.*' => 'Write an age from 0 to 120, or leave it empty.', 'parts.*' => "At most {$n['mostBands']} lines for each value.",
            'steps.*.from.*' => 'Write a number.', 'steps.*.one.*' => "Write 1 to {$n['mostPoints']}, or leave it empty.", 'steps.*.again.*' => 'Choose how often.', 'steps.*.words.*' => 'Write what has to be done, 3 to 300 letters.', 'steps.*' => "Write 1 to {$n['mostSteps']} lines."]);
        /** @var array<string, mixed> $parts */
        $parts = $said['parts'];
        $desk->save(['replaces' => $said['replaces'] ?? null, 'name' => $this->plain($said['name']), 'source' => $this->plain($said['source']), 'from' => (int) $said['from'], 'to' => isset($said['to']) ? (int) $said['to'] : null, 'pregnant' => $request->boolean('pregnant'), 'parts' => $parts,
            'steps' => array_values(array_map(fn (array $s): array => ['from' => (int) $s['from'], 'one' => isset($s['one']) ? (int) $s['one'] : null, 'again' => (int) $s['again'], 'call' => (string) ($s['call'] ?? ''), 'words' => $this->plain((string) $s['words'])], $said['steps']))], $this->me($request));

        return to_route('centre.wardscores')->with('message', $this->done('Saved', 'It counts for nobody before the clinical lead has signed it.'));
    }

    public function signScore(Request $request, ScoreDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::RoundWards);
        $said = $request->validate(['read' => ['accepted'], 'as' => ['required', 'string', 'min:3', 'max:200']], ['read.*' => 'Compare every number, then tick the box.', 'as.*' => 'Write in which duty you sign.']);
        $desk->sign($this->named($request, 'wardscore'), $this->plain($said['as']), $this->me($request));

        return to_route('centre.wardscores')->with('message', $this->done('Signed', 'It counts from the next measurement on.'));
    }

    public function scoreOff(Request $request, ScoreDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::WriteScores);
        $desk->off($this->named($request, 'wardscore'), $this->me($request));

        return to_route('centre.wardscores')->with('message', $this->done('Taken away', 'From now on there is no score with it. Old ones stay.'));
    }

    private function eases(Request $request): bool
    {
        return app(Updates::class)->has(NextPerson::UPDATE, $this->centre($request));
    }

    private function app(Request $request): bool
    {
        return $request->expectsJson() && ! $request->hasHeader('X-Inertia');
    }

    private function back(Request $request, string $title, string $text): RedirectResponse|JsonResponse
    {
        return $this->app($request) ? response()->json(['message' => $this->done($title, $text)]) : to_route('centre.staychart', $this->named($request, 'stay'))->with('message', $this->done($title, $text));
    }

    private function time(Request $request, string $typed): Carbon
    {
        return Carbon::createFromFormat('Y-m-d\TH:i', $typed, Country::of($this->centre($request)->country)->timezone)?->utc() ?? now();
    }

    private function plain(string $words): string
    {
        return str($words)->squish()->toString();
    }

    private function open(Request $request, Ability ...$any): void
    {
        abort_unless(app(ShiftDesk::class)->on($this->centre($request)), 404);
        abort_unless(array_any($any, fn (Ability $a): bool => $this->me($request)->may($a)), 403);
    }
}
