<?php

declare(strict_types=1);

namespace App\Http\Controllers\Hq;

use App\Access\HqAbility;
use App\Fixes\FixReport;
use App\Refusal;
use App\Support\HelpDesk;
use App\Support\HelpReport;
use App\Support\HelpRequest;
use App\Support\SupportLook;
use App\Support\SupportLooks;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Questions of centres, vendors and patients. */
final class HelpController extends HqController
{
    public function index(Request $request, HelpReport $report): Response
    {
        $this->allow($request, HqAbility::HandleHelp);

        return Inertia::render('hq/Help', [...$this->frame($request), ...$report->overview($request->boolean('all'))]);
    }

    public function show(Request $request, string $help, HelpReport $report): Response
    {
        $this->allow($request, HqAbility::HandleHelp);

        return Inertia::render('hq/HelpRequest', [...$this->frame($request), 'request' => $report->forHq(HelpRequest::query()->findOrFail($help), $this->me($request)->id), ...app(FixReport::class)->forRequest(HelpRequest::query()->findOrFail($help)), 'areas' => SupportLook::AREAS, 'hours' => SupportLook::HOURS]);
    }

    public function answer(Request $request, string $help, HelpDesk $desk): RedirectResponse
    {
        $this->allow($request, HqAbility::HandleHelp);
        $data = $request->validate(['words' => ['required', 'string', 'max:4000'], 'done' => ['boolean']], ['words.*' => 'Write the answer first.']);
        $found = HelpRequest::query()->findOrFail($help);
        DB::transaction(fn () => $desk->answer($found, trim($data['words']), (bool) ($data['done'] ?? false), $this->me($request)));

        return to_route('hq.help')->with('message', $this->done("Question {$found->number} is answered", 'The person gets a message.'));
    }

    public function askLook(Request $request, string $help, SupportLooks $looks): RedirectResponse
    {
        $this->allow($request, HqAbility::HandleHelp);
        $data = $request->validate([
            'areas' => ['required', 'array', 'min:1'], 'areas.*' => ['distinct', Rule::in(array_keys(SupportLook::AREAS))],
            'hours' => ['required', Rule::in(SupportLook::HOURS)], 'why' => ['required', 'string', 'max:300'],
        ], ['areas.*' => 'Choose at least one part.', 'why.*' => 'Write why. The centre reads it.']);
        DB::transaction(fn () => $looks->ask(HelpRequest::query()->findOrFail($help), array_values($data['areas']), (int) $data['hours'], trim($data['why']), $this->me($request)));

        return to_route('hq.help.show', $help)->with('message', $this->done('The centre is asked', 'You can look after the owner or practice manager says yes.'));
    }

    public function look(Request $request, string $look, string $area, SupportLooks $looks, HelpReport $report): Response|RedirectResponse
    {
        $this->allow($request, HqAbility::HandleHelp);
        $found = SupportLook::query()->findOrFail($look);

        try {
            $table = $looks->see($found, $area, $this->me($request));
        } catch (Refusal $no) {
            // Not back to the page before: that can be a page of the same look.
            return to_route('hq.help.show', $found->request_id)->with('message', ['kind' => 'stopped', 'title' => 'Not open', 'text' => $no->getMessage()]);
        }

        return Inertia::render('hq/Look', [...$this->frame($request), 'look' => $report->look($found), 'request' => $found->request_id, 'area' => $area, 'table' => $table]);
    }

    public function leave(Request $request, string $look, SupportLooks $looks): RedirectResponse
    {
        $this->allow($request, HqAbility::HandleHelp);
        $found = SupportLook::query()->findOrFail($look);
        $looks->leave($found, $this->me($request));

        return to_route('hq.help.show', $found->request_id)->with('message', $this->done('You are out', 'Tell the centre what you found.'));
    }
}
