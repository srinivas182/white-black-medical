<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Access\Ability;
use App\Country\Country;
use App\HospitalDay\DayDesk;
use App\HospitalJobs\JobDesk;
use App\HospitalJobs\JobLimits;
use App\HospitalJobs\JobPages;
use App\HospitalJobs\LeaveDesk;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Jobs for porters, cleaning and kitchen, the trays, and what holds people back from going home. */
final class HospitalJobsController extends CentreController
{
    public function __construct(private readonly JobLimits $limits) {}

    public function index(Request $request, JobPages $pages): Response
    {
        $this->open($request, Ability::SeeJobs);

        return Inertia::render('centre/Jobs', [...$this->frame($request), 'board' => $pages->board($this->centre($request), $this->me($request))]);
    }

    public function setup(Request $request, JobPages $pages): Response
    {
        $this->open($request, Ability::SetUpJobs);

        return Inertia::render('centre/JobSetup', [...$this->frame($request), 'page' => $pages->setup()]);
    }

    public function kind(Request $request, JobDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::SetUpJobs);
        $said = $request->validate(['id' => ['nullable', 'uuid'], 'name' => ['required', 'string', 'min:2', 'max:80'], 'group' => ['required', Rule::in(array_keys($this->limits->groups))], 'person' => ['boolean'], 'words' => ['nullable', 'string', 'max:300'], 'minutes' => ['nullable', 'integer', 'between:1,'.$this->limits->number('latestMinutes')], 'active' => ['boolean']],
            ['name.*' => 'Write a name, 2 to 80 letters.', 'group.*' => 'Choose what it is.', 'words.*' => 'At most 300 letters.', 'minutes.*' => 'Write minutes, 1 to 1440, or leave it empty.']);
        $desk->kind($said['id'] ?? null, ['name' => $this->plain($said['name']), 'group' => $said['group'], 'person' => $said['group'] === 'carry' && $request->boolean('person'), 'words' => $this->plain($said['words'] ?? ''), 'minutes' => isset($said['minutes']) ? (int) $said['minutes'] : null, 'active' => $request->boolean('active', true)], $this->me($request));

        return to_route('centre.jobs.setup')->with('message', $this->done('Saved', 'It counts from now on.'));
    }

    public function reason(Request $request, LeaveDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::SetUpJobs);
        $said = $request->validate(['id' => ['nullable', 'uuid'], 'name' => ['required', 'string', 'min:2', 'max:80'], 'who' => ['nullable', 'string', 'max:80'], 'active' => ['boolean']], ['name.*' => 'Write what holds people back, 2 to 80 letters.', 'who.*' => 'At most 80 letters.']);
        $desk->reason($said['id'] ?? null, $this->plain($said['name']), $this->plain($said['who'] ?? ''), $request->boolean('active', true), $this->me($request));

        return to_route('centre.jobs.setup')->with('message', $this->done('Saved', 'It counts from now on.'));
    }

    public function ask(Request $request, JobDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::AskJobs);
        $said = $request->validate(['kind' => ['required', 'uuid'], 'stay' => ['nullable', 'uuid'], 'place' => ['nullable', 'string', 'max:120'], 'goal' => ['nullable', 'string', 'max:120'], 'needs' => ['nullable', 'string', 'max:200'], 'first' => ['boolean'], 'at' => ['nullable', 'date_format:Y-m-d H:i'], 'key' => ['required', 'uuid']],
            ['kind.*' => 'Choose what has to be done.', 'stay.*' => 'Choose a person.', 'place.*' => 'At most 120 letters.', 'goal.*' => 'At most 120 letters.', 'needs.*' => 'At most 200 letters.', 'at.*' => 'Choose a day and a time.']);
        $desk->ask(['kind' => $said['kind'], 'stay' => $said['stay'] ?? null, 'place' => $this->plain($said['place'] ?? ''), 'goal' => $this->plain($said['goal'] ?? ''), 'needs' => $this->plain($said['needs'] ?? ''), 'first' => $request->boolean('first'), 'at' => $this->when($request, $said['at'] ?? null), 'key' => $said['key']], $this->centre($request), $this->me($request));

        return back()->with('message', $this->done('It is on the list', 'You see here who takes it. If nobody does, call.'));
    }

    public function step(Request $request, string $hospitaljob, string $step, JobDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::SeeJobs);
        $step === 'off' || $this->allow($request, Ability::DoJobs);
        $said = $request->validate(['key' => ['required', 'uuid'], 'words' => [Rule::requiredIf(in_array($step, ['back', 'off'], true)), 'nullable', 'string', 'min:3', 'max:200'], 'checked' => [Rule::excludeIf($step !== 'begin'), 'accepted']], ['words.*' => 'Say why, in a few words.', 'checked.*' => 'Ask for the name and the birth date, and look at the band. Then tick it.']);
        $words = in_array($step, ['back', 'off'], true) ? $this->plain($said['words'] ?? '') : null;
        /** @var 'take'|'begin'|'back'|'done'|'off' $step */
        $desk->step($hospitaljob, $step, $words, $said['key'], $this->me($request));
        [$title, $text] = match ($step) {
            'take' => ['It is yours', 'Tap "Done" when you are ready.'], 'begin' => ['Written down', 'Now you can go.'], 'back' => ['Back on the list', 'Somebody else can take it. The ward sees why.'], 'done' => ['Done', 'With the time. Thank you.'], default => ['Off the list', 'Nobody goes there any more.'],
        };

        return back()->with('message', $this->done($title, $text));
    }

    public function trays(Request $request, JobPages $pages): Response
    {
        $this->open($request, Ability::BringMeals);
        abort_unless(app(DayDesk::class)->on($this->centre($request)), 404);

        return Inertia::render('centre/Trays', [...$this->frame($request), 'list' => $pages->trays($this->centre($request), $this->me($request), $request->string('meal')->toString())]);
    }

    public function tray(Request $request, JobDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::BringMeals);
        $said = $request->validate(['meal' => ['required', 'uuid'], 'brought' => ['required', 'boolean'], 'why' => [Rule::requiredIf(! $request->boolean('brought')), 'nullable', Rule::in(array_keys($this->limits->left))], 'asked' => ['boolean'], 'key' => ['required', 'uuid']], ['why.*' => 'Choose why.', 'meal.*' => 'Choose a meal.', 'brought.*' => 'Choose one.']);
        $desk->tray(['stay' => $this->named($request, 'stay'), 'meal' => $said['meal'], 'brought' => $request->boolean('brought'), 'why' => $said['why'] ?? null, 'asked' => $request->boolean('asked'), 'key' => $said['key']], $this->centre($request), $this->me($request));

        return back()->with('message', $this->done($request->boolean('brought') ? 'Brought' : 'Written down', $request->boolean('brought') ? 'With the time.' : 'The ward sees that this person has no meal.'));
    }

    public function leaving(Request $request, JobPages $pages): Response
    {
        $this->open($request, Ability::HelpLeave);

        return Inertia::render('centre/Leaving', [...$this->frame($request), 'board' => $pages->leaving($this->centre($request), $this->me($request))]);
    }

    public function hold(Request $request, LeaveDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::HelpLeave);
        $said = $request->validate(['reason' => ['required', 'uuid'], 'words' => ['nullable', 'string', 'max:200'], 'key' => ['required', 'uuid']], ['reason.*' => 'Choose what holds this person back.', 'words.*' => 'At most 200 letters.']);
        $desk->hold($this->named($request, 'stay'), $said['reason'], $this->plain($said['words'] ?? ''), $said['key'], $this->centre($request), $this->me($request));

        return back()->with('message', $this->done('Written down', 'Everybody who helps sees it now.'));
    }

    public function solved(Request $request, LeaveDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::HelpLeave);
        $desk->solved($this->named($request, 'leavehold'), $this->centre($request), $this->me($request));

        return back()->with('message', $this->done('Solved', 'With your name and the time.'));
    }

    public function ride(Request $request, LeaveDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::HelpLeave);
        $said = $request->validate(['kind' => ['required', Rule::in(array_keys($this->limits->rides))], 'words' => ['nullable', 'string', 'max:200'], 'at' => ['nullable', 'date_format:Y-m-d H:i'], 'key' => ['required', 'uuid']], ['kind.*' => 'Choose how this person comes home.', 'words.*' => 'At most 200 letters.', 'at.*' => 'Choose a day and a time.']);
        $desk->ride($this->named($request, 'stay'), $said['kind'], $this->plain($said['words'] ?? ''), $this->when($request, $said['at'] ?? null), $said['key'], $this->centre($request), $this->me($request));

        return back()->with('message', $this->done('Written down', 'Nobody was called or booked by it. That is done by a person.'));
    }

    private function when(Request $request, ?string $at): ?Carbon
    {
        return $at === null ? null : (Carbon::createFromFormat('Y-m-d H:i', $at, Country::of($this->centre($request)->country)->timezone) ?? now())->utc();
    }

    private function plain(string $words): string
    {
        return str($words)->squish()->toString();
    }

    private function open(Request $request, Ability $needs): void
    {
        abort_unless(app(JobDesk::class)->on($this->centre($request)), 404);
        $this->allow($request, $needs);
    }
}
