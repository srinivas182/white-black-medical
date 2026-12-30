<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Access\Ability;
use App\Country\Country;
use App\HourChart\CareSheet;
use App\HourChart\CloseRules;
use App\HourChart\HourDesk;
use App\HourChart\HourPages;
use App\HourChart\SheetDesk;
use App\LastDays\WordDesk;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** The chart by the hour, and the sheets of the hospital. */
final class HourChartController extends CentreController
{
    private const array KEY = ['key' => ['required', 'uuid']];

    public function index(Request $request, HourPages $pages): Response
    {
        $this->open($request);

        return Inertia::render('centre/HourBoard', [...$this->frame($request), 'board' => $pages->board($this->centre($request), $this->me($request))]);
    }

    public function stay(Request $request, HourPages $pages): Response
    {
        $this->open($request);

        return Inertia::render('centre/StayHours', [...$this->frame($request), 'page' => $pages->stay($this->named($request, 'stay'), $this->centre($request), $this->me($request))]);
    }

    public function begin(Request $request, HourDesk $desk): RedirectResponse
    {
        $this->open($request);
        $said = $request->validate(['sheet' => ['required', 'uuid'], ...self::KEY], ['sheet.*' => 'Choose a sheet.']);
        $desk->begin($this->named($request, 'stay'), $said['sheet'], $said['key'], $this->me($request));

        return $this->back($request, 'It has begun', 'Write the first line now.');
    }

    public function end(Request $request, HourDesk $desk): RedirectResponse
    {
        $this->open($request);
        $desk->end($this->named($request, 'stay'), $this->me($request));

        return $this->back($request, 'It has ended', 'What was written stays here.');
    }

    public function write(Request $request, HourDesk $desk): RedirectResponse
    {
        $this->open($request);
        $said = $request->validate(['hour' => ['required', 'date_format:Y-m-d H:i'], 'values' => ['present', 'array'], 'note' => ['nullable', 'string', 'max:300'], ...self::KEY], ['hour.*' => 'Choose an hour.', 'note.*' => 'Use at most 300 letters.']);
        $desk->write($this->named($request, 'stay'), $this->time($request, $said['hour']), $said['values'], $this->plain($said['note'] ?? ''), $said['key'], $this->me($request));

        return $this->back($request, 'Written down', 'With your name and the time.');
    }

    public function correct(Request $request, HourDesk $desk): RedirectResponse
    {
        $this->open($request);
        $said = $request->validate(['values' => ['present', 'array'], 'note' => ['nullable', 'string', 'max:300'], 'why' => ['required', 'string', 'min:3', 'max:200'], ...self::KEY], ['why.*' => 'Write what was wrong.', 'note.*' => 'Use at most 300 letters.']);
        $desk->correct($this->named($request, 'stay'), $this->named($request, 'hourline'), $said['values'], $this->plain($said['note'] ?? ''), $this->plain($said['why']), $said['key'], $this->me($request));

        return $this->back($request, 'Corrected', 'The old line stays readable.');
    }

    public function sheets(Request $request, HourPages $pages): Response
    {
        $this->open($request);

        return Inertia::render('centre/HourSheets', [...$this->frame($request), 'page' => $pages->sheets($this->centre($request), $this->me($request), 'hours')]);
    }

    public function saveSheet(Request $request, SheetDesk $desk, CloseRules $rules): RedirectResponse
    {
        $this->open($request, Ability::WriteScores);
        $most = $rules->number('lines');
        $said = $request->validate(['replaces' => ['nullable', 'uuid'], 'name' => ['required', 'string', 'min:3', 'max:80'], 'every' => ['required', Rule::in(array_keys($rules->every))], 'lines' => ['required', 'array', 'min:1', "max:{$most}"], 'lines.*.title' => ['required', 'string', 'min:2', 'max:60'], 'lines.*.kind' => ['required', Rule::in(array_keys($rules->kinds))], 'lines.*.unit' => ['nullable', 'string', 'max:20']],
            ['name.*' => 'Give it a name.', 'every.*' => 'Choose how often.', 'lines.*.title.*' => 'Write what somebody looks at.', 'lines.*.kind.*' => 'Choose what it is.', 'lines.*.unit.*' => 'Use at most 20 letters.', 'lines.*' => "Write 1 to {$most} lines."]);
        $lines = array_values($said['lines']);
        $desk->save('hours', $said['replaces'] ?? null, $this->plain($said['name']), ['every' => (int) $said['every'], 'lines' => array_map(fn (array $l, int $i): array => ['key' => 'l'.($i + 1), 'title' => $this->plain($l['title']), 'kind' => $l['kind'], 'unit' => $l['kind'] === 'words' ? '' : $this->plain($l['unit'] ?? '')], $lines, array_keys($lines))], $this->me($request));

        return to_route('centre.hour_sheets')->with('message', $this->done('Saved for the signature', 'A doctor who did not write it has to read and sign it.'));
    }

    /** For both kinds of sheets. */
    public function sheetEnds(Request $request, SheetDesk $desk): RedirectResponse
    {
        $sign = $this->named($request, 'end') === 'sign';
        $kind = CareSheet::query()->findOrFail($this->named($request, 'caresheet'))->kind;
        $this->allow($request, $sign ? Ability::RoundWards : Ability::WriteScores);
        abort_unless($kind === 'hours' ? app(HourDesk::class)->on($this->centre($request)) : app(WordDesk::class)->on($this->centre($request)), 404);
        $sign && $request->validate(['read' => ['accepted']], ['read.*' => 'Read every line first, and tick it.']);
        $sign ? $desk->sign($this->named($request, 'caresheet'), $this->me($request)) : $desk->off($this->named($request, 'caresheet'), $this->me($request));

        return to_route($kind === 'hours' ? 'centre.hour_sheets' : 'centre.last_sheets')->with('message', $this->done($sign ? 'Signed' : 'Taken away', $sign ? 'It counts from now on. What has begun goes on with the old one.' : 'What has begun goes on with it.'));
    }

    private function back(Request $request, string $title, string $text): RedirectResponse
    {
        return to_route('centre.stayhours', $this->named($request, 'stay'))->with('message', $this->done($title, $text));
    }

    private function time(Request $request, string $typed): Carbon
    {
        return Carbon::createFromFormat('Y-m-d H:i', $typed, Country::of($this->centre($request)->country)->timezone)?->utc() ?? now();
    }

    private function plain(string $words): string
    {
        return str($words)->squish()->toString();
    }

    private function open(Request $request, Ability $ability = Ability::NurseWards): void
    {
        $this->allow($request, $ability);
        abort_unless(app(HourDesk::class)->on($this->centre($request)), 404);
    }
}
