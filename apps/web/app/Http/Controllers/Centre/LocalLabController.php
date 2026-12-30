<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Access\Ability;
use App\Collecting\OutsideResults;
use App\Country\Country;
use App\LabTrial\LabTrialRules;
use App\LabTrial\UnknownNames;
use App\LocalLab\LabMonth;
use App\LocalLab\LocalLabPages;
use App\LocalLab\OutsideReader;
use App\LocalLab\SameTests;
use App\Look\Looks;
use App\Matching\Shapes;
use App\Matching\UnknownColumns;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Inertia\Inertia;
use Inertia\Response;

/** Names of tests, files of other laboratories, and one month of the laboratory on paper. */
final class LocalLabController extends CentreController
{
    public function index(Request $request, LocalLabPages $pages): Response
    {
        $this->open($request, Ability::SetUpLab, Ability::TypeResults, Ability::KeepLab);

        return Inertia::render('centre/LocalLab', [...$this->frame($request), 'page' => [...$pages->page($this->centre($request), $this->me($request)), 'reads' => app(OutsideResults::class)->on($this->centre($request))], 'columns' => $request->session()->get('columns'), 'ask' => $request->session()->get('ask')]);
    }

    public function link(Request $request, SameTests $same): RedirectResponse
    {
        $this->open($request, Ability::SetUpLab);
        $said = $request->validate(['name' => ['nullable', 'uuid'], 'compared' => ['exclude_if:name,null', 'accepted']], ['name.*' => 'Choose a test.', 'compared.*' => 'Compare it with the handbook first. The same name can mean two tests.']);
        $same->link($this->named($request, 'test'), $said['name'] ?? null, $this->centre($request), $this->me($request));

        return back()->with('message', isset($said['name']) ? $this->done('Written down', 'You find it under each of these names now. Numbers and ranges stay as each laboratory gives them.') : $this->done('Taken away', 'It is a test on its own again.'));
    }

    public function read(Request $request, OutsideReader $reader): RedirectResponse
    {
        $this->open($request, Ability::TypeResults);
        app(OutsideResults::class)->on($this->centre($request)) || abort(404);
        $rules = app(LabTrialRules::class);
        $said = $request->validate([
            'lab' => ['required', 'uuid'], 'file' => ['required', 'file', 'max:'.intdiv($rules->mostBytes, 1000)], 'number' => ['required', 'string', 'min:2', 'max:60'], 'signed' => ['required', 'string', 'min:2', 'max:80'],
            'day' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.Country::of($this->centre($request)->country)->today()->toDateString()], 'mark' => ['nullable', 'string', 'size:64'], 'chosen' => ['array:'.implode(',', array_keys($rules->columns))], 'chosen.*' => ['nullable', 'integer', 'min:0', 'max:200'],
            'names' => ['array', 'max:60'], 'names.*.said' => ['required', 'string', 'max:300'], 'names.*.to' => ['nullable', 'string', 'max:120'],
        ], ['lab.*' => 'Choose the laboratory.', 'file.required' => 'Choose the file.', 'file.*' => 'This file is too big. Ask for one day at a time.', 'number.*' => 'Type the number of the report.', 'signed.*' => 'Type who signed it at the laboratory.', 'day.*' => 'Type the day of the report.', 'chosen.*' => 'Choose a column of this file.']);
        $file = $request->file('file');
        $chosen = array_map(intval(...), array_filter($said['chosen'] ?? [], is_numeric(...)));

        try {
            $made = $reader->read($file instanceof UploadedFile ? (string) $file->get() : '', $said['lab'], app(Shapes::class)->known('outside-lab', $chosen, $said['mark'] ?? '', $this->me($request)), array_column(array_map(fn (array $x): array => ['said' => $x['said'], 'to' => (string) ($x['to'] ?? '')], $said['names'] ?? []), 'to', 'said'),
                ['number' => $this->plain($said['number']), 'signed' => $this->plain($said['signed']), 'day' => $said['day']], $this->centre($request), $this->me($request));
        } catch (UnknownColumns $e) {
            return back()->withErrors(['columns' => $chosen === [] ? $e->getMessage() : 'Choose the number on the tube, the test and the result.'])->with('columns', ['mark' => $e->mark, 'names' => $e->names, 'examples' => $e->examples]);
        } catch (UnknownNames $e) {
            return back()->withErrors(['names' => $e->getMessage()])->with('ask', array_map(fn (string $k, array $a): array => ['key' => $k, ...$a], array_keys($e->ask), $e->ask));
        }

        $look = $made->look === 0 ? '' : ($made->look === 1 ? ' One needs a look. It stands below.' : " {$made->look} need a look. They stand below.");

        if ($made->body['now'] > 0) {
            return to_route('centre.collect')->with('message', ['kind' => 'stopped', 'title' => $made->body['now'] === 1 ? 'One result cannot wait' : "{$made->body['now']} results cannot wait", 'text' => "Bring the paper to a second person now, who compares and releases it. {$made->taken} came in all.{$look}"]);
        }

        return to_route('centre.tests.local')->with('message', $made->taken === 0 && $made->look > 0
            ? ['kind' => 'stopped', 'title' => 'Nothing was taken over', 'text' => trim($look)]
            : ($made->taken === 0 ? $this->done('Nothing new', 'Every result of this file was here already. Nothing counts twice.')
                : $this->done($made->taken === 1 ? 'One result is here' : "{$made->taken} results are here", 'No doctor sees them yet. A second person compares each one with the paper.'.$look)));
    }

    public function month(Request $request, LabMonth $months): Response
    {
        $this->open($request, Ability::KeepLab);
        $month = $request->string('month')->toString();
        $now = Country::of($this->centre($request)->country)->today();
        $month = preg_match('/^20\d{2}-(0[1-9]|1[0-2])$/', $month) === 1 && $month <= $now->format('Y-m') ? $month : $now->copy()->subMonthNoOverflow()->format('Y-m');
        $look = app(Looks::class)->of($this->centre($request));

        return Inertia::render('centre/LabMonth', ['page' => $months->page($month, $this->centre($request)), 'centre' => $look->name(), 'look' => $look->front(), 'made' => $now->toDateString(), 'by' => $this->me($request)->name]);
    }

    private function open(Request $request, Ability ...$one): void
    {
        app(SameTests::class)->on($this->centre($request)) || abort(404);
        abort_unless(array_any($one, fn (Ability $a): bool => $this->me($request)->may($a)), 403);
    }

    private function plain(string $words): string
    {
        return str($words)->squish()->toString();
    }
}
