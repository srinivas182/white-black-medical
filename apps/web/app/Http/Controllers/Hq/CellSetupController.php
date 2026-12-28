<?php

declare(strict_types=1);

namespace App\Http\Controllers\Hq;

use App\Access\HqAbility;
use App\CellSetup\SetupReport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** The steps to a new cell. */
final class CellSetupController extends HqController
{
    public function show(Request $request, string $cell, SetupReport $report): Response
    {
        $this->allow($request, HqAbility::HandleUpdates);

        return Inertia::render('hq/CellSetup', [...$this->frame($request), 'page' => $report->page($cell)]);
    }

    public function mark(Request $request, string $cell, SetupReport $report): RedirectResponse
    {
        $this->allow($request, HqAbility::HandleUpdates);
        $said = $request->validate(['step' => ['required', 'string', 'max:10'], 'done' => ['required', 'boolean'], 'why' => ['required', 'string', 'min:5', 'max:200']], ['why.*' => 'Say in a few words what was done, or what is wrong. No password and no key.']);
        $report->mark($cell, $said['step'], $request->boolean('done'), str($said['why'])->squish()->toString(), $this->me($request));

        return back()->with('message', $this->done($request->boolean('done') ? 'Ticked' : 'Open again', 'Your name stands beside it.'));
    }
}
