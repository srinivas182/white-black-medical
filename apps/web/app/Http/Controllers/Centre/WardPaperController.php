<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Access\Ability;
use App\Country\Country;
use App\Identity\QuietSession;
use App\Wards\PaperDesk;
use App\Wards\PaperPages;
use App\Wards\WardRules;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Session\Store;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** A ward without network: the list on paper, typing it in later, and the practice of it. */
final class WardPaperController extends CentreController
{
    public function index(Request $request): Response
    {
        $this->open($request, Ability::UseWardPaper, Ability::SetWardPaper);

        return Inertia::render('centre/WardPapers', [...$this->frame($request), 'board' => app(PaperPages::class)->board($this->centre($request), $this->me($request)), 'mayPrint' => $this->me($request)->may(Ability::UseWardPaper)]);
    }

    public function paper(Request $request): Response
    {
        $this->open($request, Ability::UseWardPaper);

        return Inertia::render('centre/WardSheet', [...$this->frame($request), 'paper' => app(PaperPages::class)->paper($this->named($request, 'ward'), $request->boolean('why') && $this->me($request)->may(Ability::ReadStays), $this->centre($request), $this->me($request))]);
    }

    /** The numbers to hang up. No patient stands on it. */
    public function card(Request $request): Response
    {
        $this->open($request, Ability::UseWardPaper, Ability::SetWardPaper);

        return Inertia::render('centre/WardCard', [...$this->frame($request), 'card' => app(PaperPages::class)->card($this->centre($request))]);
    }

    /** The computer of a ward asks for this by itself every few minutes. That does not keep anybody signed in. */
    public function pack(Request $request): JsonResponse
    {
        $this->open($request, Ability::UseWardPaper);
        $session = $request->session();
        $session instanceof Store && QuietSession::start($session);

        return response()->json(app(PaperPages::class)->pack($this->centre($request), $this->me($request)))->header('Cache-Control', 'no-store');
    }

    /** Also what was printed from a locked list arrives here, when there is network again. */
    public function printed(Request $request): JsonResponse
    {
        // Not asked if the switch is still on: the paper is out there anyway.
        $this->allow($request, Ability::UseWardPaper);
        $said = $request->validate(['person_id' => ['required', 'uuid'], 'key' => ['required', 'uuid'], 'ward' => ['required', 'uuid'], 'people' => ['required', 'integer', 'between:0,1000'], 'way' => ['required', Rule::in(['page', 'kept'])], 'at' => ['required', 'date']]);
        abort_unless($said['person_id'] === $this->me($request)->id, 409, 'Somebody else is signed in on this computer, or another centre is open.');
        app(PaperDesk::class)->printed($said['ward'], (int) $said['people'], $said['way'], Carbon::parse($said['at'])->utc(), $said['key'], $this->centre($request), $this->me($request));

        return response()->json(['state' => 'done']);
    }

    public function number(Request $request, PaperDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::SetWardPaper);
        $said = $request->validate(['title' => ['required', 'string', 'min:2', 'max:80'], 'phone' => ['required', 'string', 'max:30', 'regex:/^[0-9+*#() -]{2,30}$/'], 'key' => ['required', 'uuid']], ['title.*' => 'Write who answers there.', 'phone.*' => 'Write the number. A short number inside the house is fine.']);
        $desk->number($this->plain($said['title']), trim($said['phone']), $said['key'], $this->me($request));

        return back()->with('message', $this->done('It is on the card', 'Print the card again, and hang it up.'));
    }

    public function numberOff(Request $request, PaperDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::SetWardPaper);
        $desk->numberOff($this->named($request, 'wardnumber'), $this->me($request));

        return back()->with('message', $this->done('It is off the card', 'Take the old cards down.'));
    }

    public function startGap(Request $request, PaperDesk $desk, WardRules $rules): RedirectResponse
    {
        $this->open($request, Ability::UseWardPaper);
        $said = $request->validate(['ward' => ['required', 'uuid'], 'from' => ['required', 'date_format:Y-m-d\TH:i'], 'until' => ['required', 'date_format:Y-m-d\TH:i'], 'why' => ['required', Rule::in(array_keys($rules->paper['why']))], 'words' => ['nullable', 'string', 'max:300'], 'key' => ['required', 'uuid']],
            ['ward.*' => 'Choose a ward.', 'from.*' => 'Write when it began.', 'until.*' => 'Write when it was over.', 'why.*' => 'Choose what it was.', 'words.*' => 'At most 300 letters.']);
        $gap = $desk->gap($said['ward'], $this->time($request, $said['from']), $this->time($request, $said['until']), $said['why'], $this->plain($said['words'] ?? '') ?: null, $said['key'], $this->centre($request), $this->me($request));

        return to_route('centre.wardgap', $gap->id)->with('message', $this->done('Now type in what stands on paper', 'Patient by patient. The page shows who is missing.'));
    }

    public function gap(Request $request): Response
    {
        $this->open($request, Ability::UseWardPaper);

        return Inertia::render('centre/WardGap', [...$this->frame($request), 'gap' => app(PaperPages::class)->gap($this->named($request, 'wardgap'), $this->centre($request), $this->me($request))]);
    }

    public function late(Request $request, PaperDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::UseWardPaper);
        $said = $request->validate(['stay' => ['required', 'uuid'], 'kind' => ['required', Rule::in(['task', 'care', 'seen', 'call'])], 'task' => ['nullable', 'uuid'], 'words' => ['nullable', 'string', 'min:3', 'max:500'], 'at' => ['required', 'date_format:Y-m-d\TH:i'], 'by' => ['required', 'uuid'], 'key' => ['required', 'uuid']],
            ['kind.*' => 'Choose what it is.', 'task.*' => 'Choose the task.', 'words.*' => 'Write what stands on the paper, 3 to 500 letters.', 'at.*' => 'Write the time that stands on the paper.', 'by.*' => 'Choose whose name stands on the paper.']);
        $desk->late($this->named($request, 'wardgap'), ['stay' => $said['stay'], 'kind' => $said['kind'], 'task' => $said['task'] ?? null, 'words' => $this->plain($said['words'] ?? '') ?: null, 'at' => $this->time($request, $said['at']), 'by' => $said['by'], 'key' => $said['key']], $this->centre($request), $this->me($request));

        return back()->with('message', $this->done('It is in the program', 'With the time of the paper, and both names.'));
    }

    public function wrong(Request $request, PaperDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::UseWardPaper);
        $said = $request->validate(['why' => ['required', 'string', 'min:3', 'max:200'], 'key' => ['required', 'uuid']], ['why.*' => 'Write what is wrong with it.']);
        $desk->wrong($this->named($request, 'wardgap'), $this->named($request, 'wardlate'), $this->plain($said['why']), $said['key'], $this->centre($request), $this->me($request));

        return back()->with('message', $this->done('It is marked as wrong', 'It stays readable. Now type it in again, if it belongs here.'));
    }

    public function look(Request $request, PaperDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::UseWardPaper);
        $said = $request->validate(['stay' => ['required', 'uuid'], 'kind' => ['required', Rule::in(['in', 'none', 'again'])], 'key' => ['required', 'uuid']]);
        $desk->look($this->named($request, 'wardgap'), $said['stay'], $said['kind'], $said['key'], $this->centre($request), $this->me($request));

        return back()->with('message', $said['kind'] === 'again' ? $this->done('Open again', 'Type in what is missing.') : $this->done('This patient is done', 'Go on with the next one.'));
    }

    public function finish(Request $request, PaperDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::UseWardPaper);
        $said = $request->validate(['compared' => ['accepted'], 'lesson' => ['nullable', 'string', 'max:500']], ['compared.*' => 'Compare each paper with the program, then tick the box.', 'lesson.*' => 'At most 500 letters.']);
        $desk->finish($this->named($request, 'wardgap'), $this->plain($said['lesson'] ?? '') ?: null, $this->centre($request), $this->me($request));

        return to_route('centre.wardpapers')->with('message', $this->done('Everything is in', 'What happens with the papers now is a rule of your hospital.'));
    }

    public function drill(Request $request, PaperDesk $desk, WardRules $rules): RedirectResponse
    {
        $this->open($request, Ability::UseWardPaper, Ability::SetWardPaper);
        $said = $request->validate(['ward' => ['required', 'uuid'], 'day' => ['required', 'date_format:Y-m-d'], 'people' => ['required', 'array', 'min:1', 'max:60'], 'people.*' => ['uuid'], 'steps' => ['present', 'array'], 'steps.*' => [Rule::in(array_keys($rules->paper['steps']))], 'minutes' => ['nullable', 'integer', 'between:0,600'], 'words' => ['required', 'string', 'min:3', 'max:500'], 'key' => ['required', 'uuid']],
            ['ward.*' => 'Choose a ward.', 'day.*' => 'Choose the day.', 'people.*' => 'Choose who took part.', 'steps.*' => 'Tick what worked.', 'minutes.*' => 'Write 0 to 600 minutes, or leave it empty.', 'words.*' => 'Write what went wrong and what you change. Nothing? Write that.']);
        $desk->drill(['ward' => $said['ward'], 'day' => $said['day'], 'people' => array_values(array_unique($said['people'])), 'steps' => array_values(array_unique($said['steps'])), 'minutes' => isset($said['minutes']) ? (int) $said['minutes'] : null, 'words' => $this->plain($said['words']), 'key' => $said['key']], $this->centre($request), $this->me($request));

        return back()->with('message', $this->done('The practice is written down', 'The next date stands beside the ward.'));
    }

    public function rule(Request $request, PaperDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::SetWardPaper);
        $said = $request->validate(['days' => ['required', 'integer', 'between:7,730'], 'words' => ['required', 'string', 'min:3', 'max:200'], 'key' => ['required', 'uuid']], ['days.*' => 'Write 7 to 730 days.', 'words.*' => 'Write who decided it.']);
        $desk->rule((int) $said['days'], $this->plain($said['words']), $said['key'], $this->me($request));

        return back()->with('message', $this->done('Saved', 'Each ward shows its next date.'));
    }

    /** The clock on the wall of the hospital. */
    private function time(Request $request, string $said): Carbon
    {
        return Carbon::parse($said, Country::of($this->centre($request)->country)->timezone)->utc();
    }

    private function plain(string $words): string
    {
        return str($words)->squish()->toString();
    }

    private function open(Request $request, Ability ...$any): void
    {
        abort_unless(app(PaperDesk::class)->on($this->centre($request)), 404);
        array_any($any, fn (Ability $a): bool => $this->me($request)->may($a)) || $this->allow($request, $any[0]);
    }
}
