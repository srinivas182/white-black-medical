<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Access\Ability;
use App\Country\Country;
use App\LabTrial\LabFileReader;
use App\LabTrial\LabTrial;
use App\LabTrial\LabTrialDesk;
use App\LabTrial\LabTrialReport;
use App\LabTrial\LabTrialRules;
use App\LabTrial\TrialState;
use App\LabTrial\UnknownNames;
use App\Look\Looks;
use App\Matching\Shapes;
use App\Matching\UnknownColumns;
use App\Switching\SwitchingReport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** The own laboratory beside the system of before, and the page that joins it with the claims. */
final class LabTrialController extends CentreController
{
    public function index(Request $request): Response
    {
        $this->inside($request);

        return Inertia::render('centre/LabTrial', [...$this->frame($request), 'page' => app(LabTrialReport::class)->page($this->centre($request), $this->me($request)), 'columns' => $request->session()->get('columns'), 'ask' => $request->session()->get('ask')]);
    }

    public function paper(Request $request): Response
    {
        $this->inside($request);
        $look = app(Looks::class)->of($this->centre($request));

        return Inertia::render('centre/LabTrialPaper', ['page' => app(LabTrialReport::class)->paper(LabTrial::query()->findOrFail($this->named($request, 'pilot')), $this->centre($request), $this->me($request)), 'centre' => $look->name(), 'look' => $look->front(), 'made' => Country::of($this->centre($request)->country)->today()->toDateString(), 'by' => $this->me($request)->name]);
    }

    public function start(Request $request): RedirectResponse
    {
        $this->can($request, Ability::KeepLab);
        $said = $request->validate(['system' => ['required', 'string', 'min:2', 'max:80'], 'from' => ['required', 'date_format:Y-m-d'], 'tests' => ['required', 'array', 'min:1', 'max:200'], 'tests.*' => ['uuid', 'distinct'], 'least' => ['required', 'integer', 'between:1,1000'], 'leads' => ['accepted']],
            ['system.*' => 'Type the name of the other system.', 'from.*' => 'Choose the first day.', 'tests.*' => 'Choose at least one test.', 'least.*' => 'Type a number from 1 to 1000. Your laboratory decides it.', 'leads.*' => 'Everybody has to know this before you begin.']);
        app(LabTrialDesk::class)->start($this->plain($said['system']), $said['from'], array_values($said['tests']), (int) $said['least'], $this->centre($request), $this->me($request));

        return to_route('centre.lab-trial')->with('message', $this->done('It begins', 'Type each result in both systems. The other one leads: no doctor and no patient gets a result of these tests from here.'));
    }

    public function limits(Request $request): RedirectResponse
    {
        $this->can($request, Ability::KeepLab);
        $said = $request->validate(['limits' => ['required', 'array', 'max:40'], 'limits.*.part' => ['required', 'string', 'max:40', 'distinct'], 'limits.*.kind' => ['required', Rule::in(['same', 'plain', 'share'])], 'limits.*.amount' => ['nullable', 'string', 'max:12'], 'source' => ['required', 'string', 'min:5', 'max:200']], ['source.*' => 'Write where these numbers come from.']);
        app(LabTrialDesk::class)->limits($this->named($request, 'test'), array_values(array_map(fn (array $l): array => ['part' => $l['part'], 'kind' => $l['kind'], 'amount' => (string) ($l['amount'] ?? '')], $said['limits'])), $this->plain($said['source']), $this->centre($request), $this->me($request));

        return back()->with('message', $this->done('Written down', 'All results of this test were compared again.'));
    }

    public function read(Request $request): RedirectResponse
    {
        $this->can($request, Ability::TypeResults, Ability::ReleaseResults);
        $rules = app(LabTrialRules::class);
        $said = $request->validate(['file' => ['required', 'file', 'max:'.intdiv($rules->mostBytes, 1000)], 'mark' => ['nullable', 'string', 'size:64'], 'chosen' => ['array:'.implode(',', array_keys($rules->columns))], 'chosen.*' => ['nullable', 'integer', 'between:0,29'], 'names' => ['array', 'max:40'], 'names.*.said' => ['required', 'string', 'max:600'], 'names.*.to' => ['nullable', 'string', 'max:120']],
            ['file.required' => 'Choose the list from the other system.', 'file.*' => 'This file is too big. Take one day at a time.', 'chosen.*' => 'Choose a column of this list.']);
        $file = $request->file('file');
        $chosen = array_map(intval(...), array_filter($said['chosen'] ?? [], is_numeric(...)));

        try {
            $n = app(LabFileReader::class)->read($file instanceof UploadedFile ? (string) $file->get() : '', app(Shapes::class)->known('lab', $chosen, $said['mark'] ?? '', $this->me($request)), array_column(array_map(fn (array $x): array => ['said' => $x['said'], 'to' => (string) ($x['to'] ?? '')], $said['names'] ?? []), 'to', 'said'), $this->me($request));
        } catch (UnknownColumns $e) {
            return back()->withErrors(['columns' => $chosen === [] ? $e->getMessage() : 'Choose the number on the tube, the test and the result.'])->with('columns', ['mark' => $e->mark, 'names' => $e->names, 'examples' => $e->examples]);
        } catch (UnknownNames $e) {
            return back()->withErrors(['names' => $e->getMessage()])->with('ask', array_map(fn (string $k, array $a): array => ['key' => $k, ...$a], array_keys($e->ask), $e->ask));
        }

        return back()->with('message', $n['new'] === 0
            ? $this->done('Nothing new', 'Every result of this file was here already. Nothing counts twice.')
            : $this->done($n['new'] === 1 ? 'One result is read' : "{$n['new']} results are read", ($n['open'] === 0 ? 'No new difference.' : ($n['open'] === 1 ? 'One needs a look.' : "{$n['open']} need a look.")).($n['skipped'] === 0 ? '' : " {$n['skipped']} lines are not part of this.").' We did not keep the file.'));
    }

    public function say(Request $request): RedirectResponse
    {
        $this->can($request, Ability::TypeResults, Ability::ReleaseResults);
        $said = $request->validate(['values' => ['required', 'array', 'max:40'], 'values.*' => ['nullable', 'string', 'max:500']]);
        $row = app(LabTrialDesk::class)->say($this->named($request, 'pair'), array_map(fn (mixed $v): string => (string) $v, $said['values']), $this->me($request));

        return back()->with('message', $row->open ? $this->done('They are different', 'It stands on the list now. Somebody looks why.') : $this->done('Both say the same', $row->state === 'round' ? 'One of the two only shows fewer digits.' : 'On to the next one.'));
    }

    public function answer(Request $request): RedirectResponse
    {
        $this->can($request, Ability::ReleaseResults);
        $said = $request->validate(['reason' => ['required', Rule::in(array_keys(app(LabTrialRules::class)->reasons))], 'words' => ['nullable', 'string', 'max:300'], 'told' => ['boolean'], 'seen' => ['required', 'string', 'max:80']], ['reason.*' => 'Choose why they are different.', 'words.*' => 'Use at most 300 letters.']);
        $row = app(LabTrialDesk::class)->answer($this->named($request, 'pair'), $said['reason'], $this->plain($said['words'] ?? ''), $request->boolean('told'), $said['seen'], $this->me($request));

        return back()->with('message', $row->open ? $this->done('Written down', 'It stays open, and this test cannot be signed before it is settled.') : $this->done('Settled', 'With your name and the time.'));
    }

    public function sign(Request $request): RedirectResponse
    {
        $this->can($request, Ability::SignLabTrial, Ability::SignResults);
        $said = $request->validate(['print' => ['required', 'string', 'size:64'], 'words' => ['nullable', 'string', 'max:300'], 'looked' => ['accepted']], ['looked.*' => 'Look at the numbers first, then tick this.']);
        $desk = app(LabTrialDesk::class);
        $desk->sign($id = $this->named($request, 'test'), $said['print'], $this->plain($said['words'] ?? ''), $this->centre($request), $this->me($request));

        return back()->with('message', app(TrialState::class)->holds($id) ? $this->done('Signed for quality', 'Now a pathologist signs it too. Until then the other system leads.') : $this->done('Signed. Our program leads for this test', 'New results go out from here. Stop typing them in the other system.'));
    }

    public function leave(Request $request): RedirectResponse
    {
        $this->can($request, Ability::KeepLab);
        app(LabTrialDesk::class)->leave($this->named($request, 'test'), $this->me($request));

        return back()->with('message', $this->done('Taken out', 'Results of this test go out from here, as before.'));
    }

    public function end(Request $request): RedirectResponse
    {
        $this->can($request, Ability::KeepLab);
        $request->validate(['off' => ['accepted']], ['off.*' => 'Tick this first.']);
        app(LabTrialDesk::class)->end($this->me($request));

        return back()->with('message', $this->done('Finished', 'Our program leads for all these tests. Keep the paper in the folder of the laboratory.'));
    }

    public function stop(Request $request): RedirectResponse
    {
        $this->can($request, Ability::KeepLab);
        app(LabTrialDesk::class)->stop($this->plain($request->validate(['words' => ['required', 'string', 'min:5', 'max:200']], ['words.*' => 'Write why you stop.'])['words']), $this->me($request));

        return back()->with('message', $this->done('Stopped', 'What is not signed stays with the other system.'));
    }

    public function both(Request $request): Response
    {
        $this->allow($request, Ability::SeeSwitching);
        abort_unless(app(SwitchingReport::class)->on($this->centre($request)), 404);

        return Inertia::render('centre/Switching', [...$this->frame($request), 'page' => app(SwitchingReport::class)->page($this->centre($request))]);
    }

    private function plain(string $words): string
    {
        return str($words)->squish()->toString();
    }

    private function inside(Request $request): void
    {
        abort_unless(app(LabTrialDesk::class)->on($this->centre($request)), 404);
        $this->can($request, Ability::KeepLab, Ability::TypeResults, Ability::ReleaseResults);
    }

    private function can(Request $request, Ability ...$abilities): void
    {
        abort_unless(app(LabTrialDesk::class)->on($this->centre($request)), 404);
        abort_unless(array_any($abilities, fn (Ability $a): bool => $this->me($request)->may($a)), 403);
    }
}
