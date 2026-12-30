<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Access\Ability;
use App\StartDays\StartDaysDesk;
use App\StartDays\StartDaysPages;
use App\StartDays\StartDaysRules;
use App\StartDays\StartStates;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Theatre and emergency begin: the list, the day, two names, help on site, and the talk of each day. */
final class StartDaysController extends CentreController
{
    public function index(Request $request, StartDaysPages $pages): Response
    {
        $this->open($request);

        return Inertia::render('centre/FirstDays', [...$this->frame($request), 'plan' => $pages->all($this->centre($request), $this->me($request))]);
    }

    public function show(Request $request, StartDaysPages $pages): Response
    {
        return Inertia::render('centre/FirstDaysOne', [...$this->frame($request), 'page' => $pages->one($this->department($request), $this->centre($request), $this->me($request))]);
    }

    public function list(Request $request, StartDaysDesk $desk, StartDaysRules $rules): RedirectResponse
    {
        $d = $this->department($request, Ability::LeadStart);
        $most = $rules->number('mostReady');
        $said = $request->validate(['lines' => ['required', 'array', "max:{$most}"], 'lines.*.key' => ['nullable', 'string', 'max:20'], 'lines.*.words' => ['required', 'string', 'min:3', 'max:160']], ['lines.required' => 'Write at least one thing.', 'lines.max' => "At most {$most} things.", 'lines.*.words.*' => 'Write 3 to 160 letters.']);
        $desk->list($d, array_values(array_map(fn (array $l): array => ['key' => $l['key'] ?? null, 'words' => $this->plain((string) $l['words'])], $said['lines'])), $this->centre($request), $this->me($request));

        return $this->to($d, 'The list is written', 'What has new words has to be ticked again.');
    }

    public function ready(Request $request, StartDaysDesk $desk): RedirectResponse
    {
        $d = $this->department($request, Ability::LeadStart);
        $said = $request->validate(['ready' => ['required', 'string', 'max:20'], 'done' => ['required', 'boolean']]);
        $desk->tick($d, $said['ready'], (bool) $said['done'], $this->centre($request), $this->me($request));

        return back();
    }

    public function date(Request $request, StartDaysDesk $desk): RedirectResponse
    {
        $d = $this->department($request, Ability::LeadStart);
        $said = $request->validate(['on' => ['required', 'date_format:Y-m-d'], 'doctor' => ['required', 'uuid'], 'nurse' => ['required', 'uuid'], 'why' => ['nullable', 'string', 'min:3', 'max:300'], 'key' => ['required', 'uuid']], ['on.*' => 'Choose the day.', 'doctor.*' => 'Choose a doctor.', 'nurse.*' => 'Choose a nurse.', 'why.*' => 'Write 3 to 300 letters.']);
        $desk->date($d, ['on' => $said['on'], 'doctor' => $said['doctor'], 'nurse' => $said['nurse'], 'why' => $this->plain($said['why'] ?? '') ?: null, 'key' => $said['key']], $this->centre($request), $this->me($request));

        return $this->to($d, 'The day is written down', 'Tell the team, and both leads.');
    }

    public function sign(Request $request, StartDaysDesk $desk): RedirectResponse
    {
        $d = $this->department($request);
        $said = $request->validate(['print' => ['required', 'string', 'size:64'], 'words' => ['required', 'string', 'min:10', 'max:500']], ['words.*' => 'Write in your own words what you looked at, and what you think.']);
        $desk->sign($d, $said['print'], $this->plain($said['words']), $this->centre($request), $this->me($request));

        return $this->to($d, 'Your name stands under it', 'It opens nothing by itself.');
    }

    public function begin(Request $request, StartDaysDesk $desk): RedirectResponse
    {
        $desk->begin($d = $this->department($request, Ability::LeadStart), $this->centre($request), $this->me($request));

        return $this->to($d, 'It begins now', 'Say it aloud to the team. Talk together today, also when all goes well.');
    }

    public function over(Request $request, StartDaysDesk $desk): RedirectResponse
    {
        $d = $this->department($request, Ability::LeadStart);
        $desk->over($d, $this->words($request, 3, 300, 'Write why the first days are over.'), $this->centre($request), $this->me($request));

        return $this->to($d, 'The first days are over', 'You can still go back to the old way at any time.');
    }

    public function away(Request $request, StartDaysDesk $desk): RedirectResponse
    {
        $d = $this->department($request, Ability::LeadStart);
        $desk->back($d, $this->words($request, 3, 300, 'Write why it goes back.'), $this->centre($request), $this->me($request));

        return $this->to($d, 'It works as before again', 'Tell everybody now. What runs in the program can be finished there. For a new day, both leads look again.');
    }

    public function help(Request $request, StartDaysDesk $desk): RedirectResponse
    {
        $d = $this->department($request, Ability::LeadStart);
        $said = $request->validate(['day' => ['required', 'date_format:Y-m-d'], 'from' => ['required', 'date_format:H:i'], 'until' => ['required', 'date_format:H:i'], 'who' => ['required', 'string', 'min:2', 'max:80']], ['day.*' => 'Choose the day.', 'from.*' => 'Write the time, for example 07:00.', 'until.*' => 'Write the time, for example 15:00.', 'who.*' => 'Write the name.']);
        $minutes = fn (string $t): int => (int) substr($t, 0, 2) * 60 + (int) substr($t, 3);
        $desk->help($d, $said['day'], $minutes($said['from']), $minutes($said['until']), $this->plain($said['who']), $this->centre($request), $this->me($request));

        return $this->to($d, 'The name stands in the plan', 'The team sees who helps on this day.');
    }

    public function helpOff(Request $request, StartDaysDesk $desk): RedirectResponse
    {
        $desk->helpOff($d = $this->department($request, Ability::LeadStart), $this->named($request, 'starthelp'), $this->centre($request));

        return $this->to($d, 'Taken out', 'Is somebody else there in these hours?');
    }

    public function talk(Request $request, StartDaysDesk $desk, StartDaysRules $rules): RedirectResponse
    {
        $d = $this->department($request);
        $said = $request->validate(['words' => ['required', 'string', 'min:3', "max:{$rules->number('words')}"], 'points' => ['present', 'array', "max:{$rules->number('mostPoints')}"], 'points.*.words' => ['required', 'string', 'min:3', 'max:300'], 'points.*.serious' => ['required', 'boolean'], 'key' => ['required', 'uuid']], ['words.*' => 'Write how it goes, without the name of a patient.', 'points.*.words.*' => 'Write what has to change.', 'points.*.serious.*' => 'Say if somebody could be harmed.']);
        $desk->talk($d, $this->plain($said['words']), array_values(array_map(fn (array $p): array => ['words' => $this->plain($p['words']), 'serious' => (bool) $p['serious']], $said['points'])), $said['key'], $this->centre($request), $this->me($request));

        return $this->to($d, 'The talk is written down', 'Open points stay on top until somebody writes what was done.');
    }

    public function finish(Request $request, StartDaysDesk $desk): RedirectResponse
    {
        $d = $this->department($request);
        $desk->done($d, $this->named($request, 'startpoint'), $this->words($request, 3, 300, 'Write what was done.'), $this->centre($request), $this->me($request));

        return $this->to($d, 'Written down', 'Tell the team in the next talk.');
    }

    /** @return 'theatre'|'emergency' */
    private function department(Request $request, ?Ability $ability = null): string
    {
        $this->open($request, $ability);
        $d = $request->route('department') === 'theatre' ? 'theatre' : 'emergency';
        abort_unless(in_array($d, app(StartStates::class)->here($this->centre($request)), true), 404);

        return $d;
    }

    private function words(Request $request, int $least, int $most, string $ask): string
    {
        return $this->plain($request->validate(['words' => ['required', 'string', "min:{$least}", "max:{$most}"]], ['words.*' => $ask])['words']);
    }

    private function to(string $d, string $title, string $text): RedirectResponse
    {
        return to_route('centre.firstdays.one', $d)->with('message', $this->done($title, $text));
    }

    private function plain(string $words): string
    {
        return str($words)->squish()->toString();
    }

    private function open(Request $request, ?Ability $ability = null): void
    {
        $this->allow($request, $ability ?? Ability::SeeStart);
        abort_unless(app(StartDaysDesk::class)->on($this->centre($request)), 404);
    }
}
