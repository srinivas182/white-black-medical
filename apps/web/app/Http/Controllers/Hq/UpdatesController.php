<?php

declare(strict_types=1);

namespace App\Http\Controllers\Hq;

use App\Access\HqAbility;
use App\Updates\ReleaseDesk;
use App\Updates\UpdateDesk;
use App\Updates\UpdateReport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/** New functions: a few centres first, then more. Going on is a decision of a person, going back can happen by itself. */
final class UpdatesController extends HqController
{
    public function index(Request $request, UpdateReport $report): Response
    {
        $this->allow($request, HqAbility::HandleUpdates);

        return Inertia::render('hq/Updates', [...$this->frame($request), ...$report->page()]);
    }

    public function show(Request $request, string $update, UpdateReport $report): Response
    {
        $this->allow($request, HqAbility::HandleUpdates);

        return Inertia::render('hq/Update', [...$this->frame($request), ...$report->file($update, trim($request->string('find')->limit(80, '')->toString()))]);
    }

    public function start(Request $request, string $update, UpdateDesk $desk): RedirectResponse
    {
        $this->allow($request, HqAbility::HandleUpdates);
        $data = $request->validate(['centres' => ['required', 'array', 'max:50'], 'centres.*' => ['uuid'], 'law' => ['boolean']], ['centres.*' => 'Choose the centres that get it first.', 'centres.required' => 'Choose the centres that get it first.']);
        DB::transaction(fn () => $desk->start($update, array_values($data['centres']), (bool) ($data['law'] ?? false), $this->me($request)));

        return $this->to($update, 'The first centres have it', 'Now let them work with it for a day. If it makes errors, it goes back by itself.');
    }

    public function next(Request $request, string $update, UpdateDesk $desk): RedirectResponse
    {
        $this->allow($request, HqAbility::HandleUpdates);
        $row = DB::transaction(fn () => $desk->next($update, $this->me($request)));

        return $row->state === 'done' ? $this->to($update, 'Finished', 'It belongs to the program now.') : $this->to($update, $row->percent === 100 ? 'All centres have it' : "{$row->percent}% of the centres have it", 'The numbers begin again for this step.');
    }

    public function pause(Request $request, string $update, UpdateDesk $desk): RedirectResponse
    {
        $why = $this->why($request);
        DB::transaction(fn () => $desk->pause($update, $why, $this->me($request)));

        return $this->to($update, 'Paused', 'Nobody new gets it. Who has it keeps it.');
    }

    public function goOn(Request $request, string $update, UpdateDesk $desk): RedirectResponse
    {
        $why = $this->why($request);
        DB::transaction(fn () => $desk->goOn($update, $why, $this->me($request)));

        return $this->to($update, 'It goes on', 'The same centres have it. The numbers begin again.');
    }

    public function back(Request $request, string $update, UpdateDesk $desk): RedirectResponse
    {
        $why = $this->why($request);
        DB::transaction(fn () => $desk->back($update, $why, $this->me($request)));

        return $this->to($update, 'Taken back', 'No centre has it any more, from the next page on. They read it on My day.');
    }

    /** The checks of a release, now. */
    public function check(Request $request, ReleaseDesk $desk): RedirectResponse
    {
        $this->allow($request, HqAbility::HandleUpdates);
        $ok = $desk->write(config()->string('platform.version'), 'after', $desk->health());

        return to_route('hq.updates')->with('message', $ok ? $this->done('Everything works', 'You see each check below.') : ['kind' => 'failed', 'title' => 'Something does not work', 'text' => 'Open the newest check below and call the technician.']);
    }

    private function why(Request $request): string
    {
        $this->allow($request, HqAbility::HandleUpdates);

        return trim($request->validate(['why' => ['required', 'string', 'min:5', 'max:300']], ['why.*' => 'Say why, in a few words.'])['why']);
    }

    private function to(string $update, string $title, string $text): RedirectResponse
    {
        return to_route('hq.update', $update)->with('message', $this->done($title, $text));
    }
}
