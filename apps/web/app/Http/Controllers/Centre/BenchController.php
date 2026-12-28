<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Access\Ability;
use App\Collecting\OutsideResults;
use App\Country\Country;
use App\Lab\BenchReport;
use App\Lab\LabBench;
use App\Lab\LabMachine;
use App\Lab\LabResult;
use App\Lab\LabSetup;
use App\Lab\LabTest;
use App\Lab\LabWork;
use App\Lab\MachineDesk;
use App\Lab\Signatures;
use App\LabMachines\LinkDesk;
use App\LabMachines\MachineInbox;
use App\LabMachines\MachineSay;
use App\Plain\PlainDesk;
use App\Plain\PlainReport;
use App\Updates\Updates;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as Redirect;

/** The own laboratory: what has to be tested, checked and told. And one result, for the laboratory and for the care team. */
final class BenchController extends CentreController
{
    public function index(Request $request, BenchReport $report): Response
    {
        $this->inside($request);

        return Inertia::render('centre/Bench', [...$this->frame($request), 'board' => $report->board($this->centre($request), $this->me($request))]);
    }

    public function work(Request $request, BenchReport $report): Response
    {
        $this->inside($request);

        return Inertia::render('centre/BenchWork', [...$this->frame($request), 'page' => $report->work($this->one($request), $this->centre($request), $this->me($request))]);
    }

    public function type(Request $request, LabBench $bench): RedirectResponse
    {
        $this->open($request, Ability::TypeResults);
        $said = $request->validate(['seen' => ['required', 'integer', 'min:0'], 'values' => ['required', 'array', 'max:40'], 'values.*' => ['nullable', 'string', 'max:500'], 'words' => ['nullable', 'string', 'max:500'], 'reason' => ['nullable', 'string', 'max:300'], 'sure' => ['boolean']], ['words.*' => 'Use at most 500 letters.', 'reason.*' => 'Use at most 300 letters.']);
        $outside = $this->one($request)->outside;
        // From the paper of another laboratory: whose, which and of when.
        $paper = ! $outside ? [] : $request->validate(['number' => ['required', 'string', 'min:2', 'max:60'], 'signed' => ['required', 'string', 'min:2', 'max:80'], 'day' => ['required', 'date_format:Y-m-d']], ['number.*' => 'Type the number of the report.', 'signed.*' => 'Type who signed it at the laboratory.', 'day.*' => 'Type the day of the report.']);
        $say = $request->validate(['say' => ['nullable', 'uuid'], 'looked' => ['boolean']])['say'] ?? null;

        if ($say !== null) {
            $this->talks($request);
            $one = MachineSay::query()->where('work_id', $this->one($request)->id)->findOrFail((string) $say);
            app(MachineInbox::class)->take($one, $said['values'], $request->boolean('looked'), $request->boolean('sure'), $this->plain($said['words'] ?? ''), $this->me($request), (int) $said['seen']);

            return to_route('centre.bench.talk')->with('message', $this->done('Confirmed', 'Nobody outside the laboratory sees it before a second person has released it.'));
        }

        $work = $bench->type($this->one($request), $said['values'], $this->plain($said['words'] ?? ''), $this->plain($said['reason'] ?? ''), $request->boolean('sure'), (int) $said['seen'], $this->me($request));

        if ($work->state === 'pilot') {
            // Nobody calls from here, so the person who typed has to make sure that somebody does.
            return LabResult::query()->findOrFail($work->result_id)->flag() === 'call'
                ? to_route('centre.bench.work', $work->id)->with('message', $this->done('Typed. Now look in the other system', 'This value cannot wait. Make sure that it stands there, and that somebody calls.'))
                : to_route('centre.bench')->with('message', $this->done('Typed, only to compare', 'The other system gives this result to the doctor.'));
        }

        if ($outside) {
            app(OutsideResults::class)->paper($work, ['number' => $this->plain($paper['number']), 'signed' => $this->plain($paper['signed']), 'day' => $paper['day']], $this->centre($request));

            return to_route('centre.collect')->with('message', $this->done('Typed', 'Give the paper to a second person now, who compares and releases it.'));
        }

        return to_route('centre.bench')->with('message', $this->done('Typed', 'Nobody outside the laboratory sees it before a second person has released it.'));
    }

    public function release(Request $request, LabBench $bench): RedirectResponse
    {
        $this->open($request, Ability::ReleaseResults);
        $said = $request->validate(['seen' => ['required', 'integer', 'min:1'], 'values' => ['array', 'max:40'], 'values.*' => ['nullable', 'string', 'max:500'], 'compared' => ['accepted'], 'comment' => ['nullable', 'string', 'max:500'], 'now' => ['boolean']], ['comment.*' => 'Use at most 500 letters.', 'compared.*' => 'Compare name, tube and values with the machine, then tick the box.']);
        $work = $bench->release($this->one($request), $said['values'] ?? [], (int) $said['seen'], $this->centre($request), $this->me($request), $this->plain($said['comment'] ?? ''), $request->boolean('now'));

        if ($work->outside && $work->call !== 'open') {
            return to_route('centre.collect')->with('message', $this->done('Released', 'The person who asked can read it now.'));
        }

        return $work->call === 'open'
            ? to_route('centre.bench.work', $work->id)->with('message', $this->done('Released. Now call', 'Somebody has to hear this at once. Write down who.'))
            : to_route(app(Signatures::class)->on($this->centre($request)) ? 'centre.bench.sign' : 'centre.bench')->with('message', $this->done('Released', 'The person who asked can read it now.'));
    }

    public function back(Request $request, LabBench $bench): RedirectResponse
    {
        $this->open($request, Ability::ReleaseResults);
        $said = $request->validate(['seen' => ['required', 'integer'], 'why' => ['required', 'string', 'min:3', 'max:200']], ['why.*' => 'Say what is wrong, in a few words.']);
        $bench->back($this->one($request), $this->plain($said['why']), (int) $said['seen'], $this->me($request));

        return to_route($this->one($request)->outside ? 'centre.collect' : 'centre.bench')->with('message', $this->done('Sent back', 'It stands on the list of tests to do again.'));
    }

    public function told(Request $request, LabBench $bench): RedirectResponse
    {
        $this->inside($request);
        $said = $request->validate(['who' => ['required', 'string', 'min:2', 'max:80'], 'how' => ['required', Rule::in(['phone', 'here'])], 'reached' => ['required', 'boolean'], 'read_back' => ['boolean']], ['who.*' => 'Write the name of the person.', 'how.*' => 'Choose how.', 'reached.*' => 'Say if you reached somebody.']);
        $reached = $request->boolean('reached');
        $bench->told($this->one($request), $this->plain($said['who']), $said['how'], $reached, $request->boolean('read_back'), $this->me($request));

        return back()->with('message', $reached ? $this->done('Written down', 'With the time and your name.') : $this->done('Not reached', 'It stays on top. Call the next person now.'));
    }

    public function sure(Request $request, LabBench $bench): RedirectResponse
    {
        $this->open($request, Ability::ReleaseResults);
        $bench->sure($this->one($request), $this->plain($this->why($request)), $this->me($request));

        return back()->with('message', $this->done('Written down', 'The result stays as it is.'));
    }

    /* ---------- For the care team ---------- */

    public function result(Request $request, BenchReport $report): Response|Redirect
    {
        $this->reader($request);
        $work = $this->one($request);
        abort_if($work->released_id === null, 404);

        // A doctor can speak some words for the patient here. A browser opens the microphone only for a page that came with that permission, so it comes as a whole page.
        if (! $request->boolean('listen') && $this->me($request)->may(Ability::ShowResults) && app(PlainDesk::class)->on($this->centre($request))) {
            return Inertia::location(route('centre.tests.result', [$work->id, 'listen' => 1]));
        }

        $page = $report->work($work, $this->centre($request), $this->me($request), true);
        $plain = app(PlainDesk::class)->on($this->centre($request)) ? app(PlainReport::class)->side($work, $this->centre($request), $this->me($request)) : null;

        return Inertia::render('centre/TestsResult', [...$this->frame($request), 'page' => $page, 'plain' => $plain]);
    }

    public function seen(Request $request, LabBench $bench): RedirectResponse|JsonResponse
    {
        $this->reader($request);
        $said = $request->validate(['seen' => ['required', 'integer'], 'words' => ['nullable', 'string', 'max:300']], ['words.*' => 'Use at most 300 letters.']);
        $bench->seen($this->one($request), $this->plain($said['words'] ?? ''), (int) $said['seen'], $this->me($request));

        return $request->expectsJson() ? response()->json(['seen' => true]) : back()->with('message', $this->done('Read', 'It is off your list.'));
    }

    public function show(Request $request, LabBench $bench): RedirectResponse
    {
        $this->reader($request);
        $this->open($request, Ability::ShowResults);
        $said = $request->validate(['seen' => ['required', 'integer'], 'advice' => ['nullable', 'string', 'max:600'], 'told' => ['boolean']], ['advice.*' => 'Use at most 600 letters.']);
        $bench->show($this->one($request), $this->plain($said['advice'] ?? ''), $request->boolean('told'), (int) $said['seen'], $this->me($request));
        app(PlainDesk::class)->close($this->one($request));

        return back()->with('message', $this->done('The patient can see it', 'In the app and on the website, with your words.'));
    }

    public function hide(Request $request, LabBench $bench): RedirectResponse
    {
        $this->reader($request);
        $this->allow($request, Ability::ShowResults);
        $bench->hide($this->one($request), $this->me($request));
        app(PlainDesk::class)->close($this->one($request));

        return back()->with('message', $this->done('Taken out', 'The patient does not see it any more. It may have been read already.'));
    }

    /* ---------- Machines, and what a result looks like ---------- */

    public function machines(Request $request, BenchReport $report): Response
    {
        $this->here($request);
        abort_unless($this->isInLab($request) || $this->me($request)->may(Ability::SetUpLab), 403);

        return Inertia::render('centre/BenchMachines', [...$this->frame($request), 'page' => $report->machinePage($this->centre($request), $this->me($request))]);
    }

    public function saveMachine(Request $request, MachineDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::SetUpLab);
        $said = $request->validate([
            'id' => ['nullable', 'uuid'], 'name' => ['required', 'string', 'min:2', 'max:80'], 'hours' => ['required', 'integer', 'min:1', 'max:744'], 'active' => ['boolean'], 'copied' => ['accepted'],
            'levels' => ['required', 'array', 'min:1', 'max:12'], 'levels.*.key' => ['nullable', 'uuid'], 'levels.*.name' => ['required', 'string', 'max:60'], 'levels.*.unit' => ['nullable', 'string', 'max:20'], 'levels.*.low' => ['required', 'string', 'max:12'], 'levels.*.high' => ['required', 'string', 'max:12'],
        ], ['name.*' => 'Type the name of the machine.', 'hours.*' => 'Type whole hours from 1 to 744.', 'copied.*' => 'Compare it with the paper of the control, then tick the box.', 'levels.required' => 'Add at least one thing that is measured.', 'levels.*.*' => 'Write what is measured, and both limits.']);
        $desk->save(isset($said['id']) ? LabMachine::query()->findOrFail((string) $said['id']) : null, ['name' => $this->plain($said['name']), 'hours' => (int) $said['hours'], 'active' => $request->boolean('active', true), 'levels' => array_values(array_map(fn (array $l): array => ['key' => $l['key'] ?? null, 'name' => $this->plain($l['name']), 'unit' => $this->plain($l['unit'] ?? ''), 'low' => trim($l['low']), 'high' => trim($l['high'])], $said['levels']))], $this->me($request));

        return back()->with('message', $this->done('Saved', 'It needs a good check before the first result.'));
    }

    public function check(Request $request, MachineDesk $desk): RedirectResponse
    {
        $this->inside($request);
        $said = $request->validate(['values' => ['required', 'array', 'max:12'], 'values.*' => ['nullable', 'string', 'max:12'], 'words' => ['nullable', 'string', 'max:300']], ['values.*' => 'Type what the machine shows.', 'words.*' => 'Use at most 300 letters.']);
        $r = $desk->check(LabMachine::query()->findOrFail($this->named($request, 'machine')), $said['values'], $this->plain($said['words'] ?? ''), $this->me($request));

        return back()->with('message', $r['ok']
            ? $this->done('The machine is right', 'Results can be typed.')
            : ['kind' => 'stopped', 'title' => 'The machine is closed', 'text' => "Do not use it. To test again: {$r['back']}. Already out, and to look at again: {$r['again']}."]);
    }

    public function close(Request $request, MachineDesk $desk): RedirectResponse
    {
        $this->inside($request);
        $desk->close(LabMachine::query()->findOrFail($this->named($request, 'machine')), $this->plain($this->why($request)), $this->me($request));

        return back()->with('message', $this->done('The machine is closed', 'A good check opens it again.'));
    }

    public function test(Request $request): Response
    {
        $this->open($request, Ability::SetUpLab);
        $test = LabTest::query()->with('lab')->findOrFail($this->named($request, 'test'));
        abort_unless($test->lab->own || app(OutsideResults::class)->on($this->centre($request)), 404);
        $signing = $test->lab->own && app(Signatures::class)->on($this->centre($request)) ? ['signer' => $test->signer, 'grouped' => $test->grouped] : null;

        return Inertia::render('centre/BenchTest', [...$this->frame($request), 'test' => [...$test->only(['id', 'name', 'careful']), 'outside' => ! $test->lab->own, 'parts' => $test->parts ?? [], 'machine' => $test->machine_id, 'minutes' => $test->ready_minutes, 'signing' => $signing], 'choices' => array_values(LabMachine::query()->where('active', true)->orderBy('name')->get()->map(fn (LabMachine $m): array => $m->only(['id', 'name']))->all())]);
    }

    public function saveTest(Request $request, LabSetup $setup): RedirectResponse
    {
        $this->open($request, Ability::SetUpLab);
        $test = LabTest::query()->with('lab')->findOrFail($this->named($request, 'test'));
        abort_unless($test->lab->own || app(OutsideResults::class)->on($this->centre($request)), 404);
        $number = ['nullable', 'string', 'regex:/^-?\d{1,7}([.,]\d{1,4})?$/'];
        $said = $request->validate([
            'machine' => ['nullable', 'uuid'], 'minutes' => ['nullable', 'integer', 'min:5', 'max:43200'], 'copied' => ['accepted'], 'parts' => ['required', 'array', 'min:1', 'max:40'],
            'parts.*.key' => ['nullable', 'uuid'], 'parts.*.name' => ['required', 'string', 'max:80'], 'parts.*.unit' => ['nullable', 'string', 'max:20'], 'parts.*.kind' => ['required', Rule::in(['number', 'pick', 'words'])], 'parts.*.least' => $number, 'parts.*.jump' => ['nullable', 'integer', 'min:1', 'max:1000'], 'signer' => ['nullable', Rule::in(['any', 'pathologist'])], 'grouped' => ['boolean'],
            'parts.*.most' => $number,
            'parts.*.words' => ['array', 'max:12'], 'parts.*.words.*.word' => ['required', 'string', 'max:60'], 'parts.*.words.*.flag' => ['nullable', Rule::in(['odd', 'call'])],
            'parts.*.ranges' => ['array', 'max:12'], 'parts.*.ranges.*.sex' => ['required', Rule::in(['any', 'female', 'male'])], 'parts.*.ranges.*.from' => ['nullable', 'integer', 'min:0', 'max:120'], 'parts.*.ranges.*.to' => ['nullable', 'integer', 'min:0', 'max:120'],
            'parts.*.ranges.*.low' => $number, 'parts.*.ranges.*.high' => $number, 'parts.*.ranges.*.callLow' => $number, 'parts.*.ranges.*.callHigh' => $number,
        ], ['copied.*' => 'Compare it with the papers of your laboratory, then tick the box.', 'minutes.*' => 'Type whole minutes, 5 or more, or leave it empty.', 'parts.required' => 'Add at least one value.', 'parts.*.name.*' => 'Type the name of this value.', 'parts.*.words.*' => 'Type the word.', 'parts.*.jump.*' => 'Type whole percent from 1 to 1000, or leave it empty.', 'parts.*' => 'Type numbers such as 4.5.']);
        $setup->parts($test, array_values($said['parts']), isset($said['minutes']) ? (int) $said['minutes'] : null, $said['machine'] ?? null, Country::of($this->centre($request)->country), $this->me($request), $test->lab->own && app(Signatures::class)->on($this->centre($request)) && isset($said['signer']) ? ['signer' => $said['signer'], 'grouped' => $request->boolean('grouped')] : null);

        return to_route('centre.tests.setup')->with('message', $this->done('Saved', 'It counts from the next result on. Old results keep their ranges.'));
    }

    private function why(Request $request): string
    {
        return (string) $request->validate(['why' => ['required', 'string', 'min:3', 'max:200']], ['why.*' => 'Say why in a few words.'])['why'];
    }

    private function plain(string $words): string
    {
        return str($words)->squish()->toString();
    }

    private function one(Request $request): LabWork
    {
        return LabWork::query()->findOrFail($this->named($request, 'work'));
    }

    private function isInLab(Request $request): bool
    {
        return $this->me($request)->may(Ability::TypeResults) || $this->me($request)->may(Ability::ReleaseResults);
    }

    private function inside(Request $request): void
    {
        $this->here($request);
        abort_unless($this->isInLab($request), 403);
    }

    /** Whoever may ask for tests may read what came out, also when the pages of the laboratory are closed. A collector may not. */
    private function reader(Request $request): void
    {
        $this->allow($request, Ability::OrderTests);
        $this->allow($request, Ability::SeePatients);
    }

    private function open(Request $request, Ability $ability): void
    {
        $this->allow($request, $ability);
        $this->here($request);
    }

    private function talks(Request $request): void
    {
        abort_unless(app(LinkDesk::class)->on($this->centre($request)), 404);
    }

    private function here(Request $request): void
    {
        abort_unless(app(Updates::class)->has(LabBench::UPDATE, $this->centre($request)), 404);
    }
}
