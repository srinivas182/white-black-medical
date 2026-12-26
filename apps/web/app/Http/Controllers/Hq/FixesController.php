<?php

declare(strict_types=1);

namespace App\Http\Controllers\Hq;

use App\Access\HqAbility;
use App\FirstWeeks\TrainingRules;
use App\Fixes\Fix;
use App\Fixes\FixDesk;
use App\Fixes\FixReport;
use App\Support\HelpRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** What has to be repaired, and who hears about it. */
final class FixesController extends HqController
{
    public function index(Request $request, FixReport $report): Response
    {
        $this->allow($request, HqAbility::HandleHelp);

        return Inertia::render('hq/Fixes', [...$this->frame($request), 'page' => $report->page()]);
    }

    public function store(Request $request, FixDesk $desk): RedirectResponse
    {
        $this->allow($request, HqAbility::HandleHelp);
        $data = $request->validate([...$this->about(), 'key' => ['required', 'uuid']], $this->words());
        $desk->add(trim($data['title']), $data['kind'], $data['harm'], $data['key'], $this->me($request));

        return to_route('hq.fixes')->with('message', $this->done('On the list', 'Put questions of centres to it, from the page Help.'));
    }

    /** A question from Help goes to a fix that is there, or makes a new one. */
    public function link(Request $request, string $help, FixDesk $desk): RedirectResponse
    {
        $this->allow($request, HqAbility::HandleHelp);
        $found = HelpRequest::query()->findOrFail($help);
        $old = $request->filled('fix') ? $request->validate(['fix' => ['uuid']], ['fix.*' => 'Choose one from the list.'])['fix'] : null;
        $data = $old === null ? $request->validate([...$this->about(), 'key' => ['required', 'uuid']], $this->words()) : [];
        DB::transaction(function () use ($old, $data, $found, $request, $desk): void {
            $fix = $old !== null ? Fix::query()->whereKey($old)->firstOrFail() : $desk->add(trim($data['title']), $data['kind'], $data['harm'], $data['key'], $this->me($request));
            $desk->link($found, $fix, $this->me($request));
        });

        return to_route('hq.help.show', $help)->with('message', $this->done('On the list of fixes', 'The person who asked knows it now, and hears from us when it is finished.'));
    }

    public function update(Request $request, string $fix, FixDesk $desk): RedirectResponse
    {
        $this->allow($request, HqAbility::HandleHelp);
        $data = $request->validate([...$this->about(), 'doing' => ['required', 'boolean']], $this->words());
        $desk->change(Fix::query()->findOrFail($fix), trim($data['title']), $data['kind'], $data['harm'], (bool) $data['doing'], $this->me($request));

        return to_route('hq.fixes')->with('message', $this->done('Saved', 'Everybody of HQ sees it like this.'));
    }

    public function end(Request $request, string $fix, FixDesk $desk): RedirectResponse
    {
        $this->allow($request, HqAbility::HandleHelp);
        $data = $request->validate(['done' => ['required', 'boolean'], 'words' => ['required', 'string', 'min:10', 'max:600']], ['done.*' => 'Say if it is repaired.', 'words.*' => 'Write what everybody who asked will read, at least ten letters.']);
        $told = $desk->end(Fix::query()->findOrFail($fix), (bool) $data['done'], trim($data['words']), $this->me($request));

        return to_route('hq.fixes')->with('message', $this->done($data['done'] ? 'Repaired' : 'Closed', $told === 0 ? 'Nobody had asked for it.' : ($told === 1 ? 'The person who asked gets a message.' : "All {$told} people who asked get a message.")));
    }

    public function again(Request $request, string $fix, FixDesk $desk): RedirectResponse
    {
        $this->allow($request, HqAbility::HandleHelp);
        $desk->again(Fix::query()->findOrFail($fix), $this->me($request));

        return to_route('hq.fixes')->with('message', $this->done('Open again', 'It stands on the list as "We work on it".'));
    }

    /** @return array<string, list<mixed>> */
    private function about(): array
    {
        return ['title' => ['required', 'string', 'min:5', 'max:120'], 'kind' => ['required', Rule::in(array_keys(app(TrainingRules::class)->fixKinds))], 'harm' => ['required', Rule::in(array_keys(app(TrainingRules::class)->harms))]];
    }

    /** @return array<string, string> */
    private function words(): array
    {
        return ['title.*' => 'Say in a few words what it is.', 'kind.*' => 'Choose what it is.', 'harm.*' => 'Choose how much it hurts.'];
    }
}
