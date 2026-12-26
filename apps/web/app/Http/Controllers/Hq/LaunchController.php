<?php

declare(strict_types=1);

namespace App\Http\Controllers\Hq;

use App\Access\HqAbility;
use App\Launch\FirstDays;
use App\Launch\LaunchGate;
use App\Launch\LaunchList;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Going live: what has to be true, who says yes, and how the first days go. */
final class LaunchController extends HqController
{
    public function index(Request $request, LaunchGate $gate, FirstDays $first): Response
    {
        $this->allow($request, HqAbility::OpenCentres);

        return Inertia::render('hq/Launch', [...$this->frame($request), 'page' => [...$gate->page($request, $this->me($request)), 'first' => $first->board(), 'maySign' => $this->me($request)->may(HqAbility::ManageSettings)]]);
    }

    public function check(Request $request, string $check, LaunchList $list): RedirectResponse
    {
        $this->allow($request, HqAbility::ManageSettings);
        $data = $request->validate(['done' => ['required', 'boolean'], 'note' => ['required_if:done,true,1', 'nullable', 'string', 'max:300']], ['note.*' => 'Write who confirmed it, and when.']);
        $list->mark($check, (bool) $data['done'], trim($data['note'] ?? ''), $this->me($request));

        return back()->with('message', $data['done'] ? $this->done('Ticked', 'Your name and today are kept with it.') : $this->done('Taken back', 'It is open again.'));
    }

    public function yes(Request $request, string $door, LaunchGate $gate): RedirectResponse
    {
        $this->allow($request, HqAbility::ManageSettings);
        $request->validate(['sure' => ['accepted']], ['sure.*' => 'Read the list, then tick the box.']);
        $open = $gate->yes($door, $request, $this->me($request));

        return back()->with('message', $open ? $this->done('The door is open', 'Two people have said yes. Look at the first days each morning.') : $this->done('Your yes is written down', 'Now a second person has to say yes.'));
    }

    public function stop(Request $request, string $door, LaunchGate $gate): RedirectResponse
    {
        $this->allow($request, HqAbility::ManageSettings);
        $why = trim($request->validate(['why' => ['required', 'string', 'min:3', 'max:300']], ['why.*' => 'Say why in a few words.'])['why']);
        $gate->stop($door, $why, $this->me($request));

        return back()->with('message', $this->done('Stopped', 'Centres that are open go on. To open the door again, two people have to say yes.'));
    }
}
