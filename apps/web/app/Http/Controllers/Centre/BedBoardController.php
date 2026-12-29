<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Access\Ability;
use App\Wards\BedDesk;
use App\Wards\BedReport;
use App\Wards\Stay;
use App\Wards\StayPlan;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Cleaning, what a bed has, wishes, and beds that are held. */
final class BedBoardController extends CentreController
{
    public function cleaning(Request $request, BedReport $report): Response
    {
        $this->open($request, Ability::CleanBeds);

        return Inertia::render('centre/BedClean', [...$this->frame($request), 'clean' => $report->cleaning($this->centre($request), $this->me($request))]);
    }

    public function begin(Request $request, BedDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::CleanBeds);
        $bed = $desk->begin($this->named($request, 'bed'), $this->me($request));

        return back()->with('message', $this->done("Bed {$bed->name} is yours", 'Tap "It is clean" when you are ready.'));
    }

    public function first(Request $request, BedDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::GiveBeds);
        $said = $request->validate(['first' => ['required', 'boolean'], 'words' => ['nullable', 'string', 'max:120']]);
        $bed = $desk->first($this->named($request, 'bed'), (bool) $said['first'], $this->plain($said['words'] ?? ''), $this->me($request));

        return back()->with('message', $this->done($said['first'] ? "Bed {$bed->name} comes first" : 'Saved', 'Whoever cleans sees it on the list.'));
    }

    public function aim(Request $request, BedDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::SetUpWards);
        $said = $request->validate(['minutes' => ['nullable', 'integer', 'between:5,1440']], ['minutes.*' => 'Write minutes, 5 to 1440, or leave it empty.']);
        $desk->aim(isset($said['minutes']) ? (int) $said['minutes'] : null, $this->me($request));

        return back()->with('message', $this->done('Saved', isset($said['minutes']) ? 'Beds that wait longer stand out on the list.' : 'No bed is called late any more.'));
    }

    public function addMark(Request $request, BedDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::SetUpWards);
        $desk->mark($this->plain($request->validate(['name' => ['required', 'string', 'max:40']], ['name.*' => 'Write a word, for example Oxygen. At most 40 letters.'])['name']), $this->me($request));

        return back()->with('message', $this->done('It is on the list', 'Now choose the beds that have it.'));
    }

    public function markOff(Request $request, BedDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::SetUpWards);
        $desk->markOff($this->named($request, 'mark'), $this->me($request));

        return back()->with('message', $this->done('Off the list', 'Nobody can wish for it any more.'));
    }

    public function marked(Request $request, BedDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::SetUpWards);
        $said = $request->validate(['beds' => ['present', 'array', 'max:5000'], 'beds.*' => ['uuid']]);
        $many = $desk->marked($this->named($request, 'mark'), array_values($said['beds']), $this->me($request));

        return back()->with('message', $this->done('Saved', $many === 1 ? '1 bed has it.' : "{$many} beds have it."));
    }

    public function wishStay(Request $request, BedDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::AskStay, Ability::GiveBeds);
        $desk->wish(Stay::query()->findOrFail($this->named($request, 'stay')), $this->wishes($request));

        return back()->with('message', $this->done('Saved', 'The beds are sorted by it.'));
    }

    public function wishPlan(Request $request, BedDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::PlanStays, Ability::GiveBeds);
        $desk->wish(StayPlan::query()->findOrFail($this->named($request, 'coming')), $this->wishes($request));

        return back()->with('message', $this->done('Saved', 'It goes with this person on the day.'));
    }

    public function likely(Request $request, BedDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::AskStay, Ability::GiveBeds, Ability::EndStays);
        $day = $request->validate(['day' => ['nullable', 'date_format:Y-m-d']], ['day.*' => 'Choose a day.'])['day'] ?? null;
        $desk->likely($this->named($request, 'stay'), $day, $this->centre($request), $this->me($request));

        return back()->with('message', $this->done('Written down', $day === null ? 'No day stands there now.' : 'It is only a guess. "May go" is still said by who treats.'));
    }

    public function hold(Request $request, BedDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::GiveBeds);
        $said = $request->validate(['bed' => ['required', 'uuid'], 'at_once' => ['required', 'boolean']], ['bed.*' => 'Choose a bed.']);
        $place = $desk->hold($this->named($request, 'coming'), $said['bed'], (bool) $said['at_once'], $this->me($request));

        return back()->with('message', $this->done("{$place} is held", $said['at_once'] ? 'From now on.' : 'From the planned day on. Until then others can use it.'));
    }

    public function letGo(Request $request, BedDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::GiveBeds);
        $desk->letGo($this->named($request, 'coming'), $this->me($request));

        return back()->with('message', $this->done('Not held any more', 'Everybody can use the bed.'));
    }

    /** @return list<string> */
    private function wishes(Request $request): array
    {
        return array_values($request->validate(['wishes' => ['present', 'array', 'max:40'], 'wishes.*' => ['uuid']])['wishes']);
    }

    /** One of these abilities is enough. */
    private function open(Request $request, Ability ...$one): void
    {
        abort_unless(array_filter($one, fn (Ability $a): bool => $this->me($request)->may($a)) !== [], 403);
        abort_unless(app(BedDesk::class)->on($this->centre($request)), 404);
    }

    private function plain(string $typed): string
    {
        return str($typed)->squish()->toString();
    }
}
