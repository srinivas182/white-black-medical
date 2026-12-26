<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Access\Ability;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Safety\PaperDesk;
use App\Safety\SafetyRules;
use App\Staff\HandOver;
use App\Staff\Learned;
use App\Staff\LeaveDesk;
use App\Staff\PeopleWorkRules;
use App\Staff\StaffLeave;
use App\Staff\StaffWork;
use App\Staff\Training;
use App\Staff\TrainingDesk;
use App\Staff\WorkReport;
use App\Updates\Updates;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Days off, who takes over, papers and training. My work: the same for the own person. */
final class WorkController extends CentreController
{
    public function index(Request $request, SafetyRules $rules): Response
    {
        $this->open($request, Ability::LookAfterPeople);

        return Inertia::render('centre/Work', [
            ...$this->frame($request), 'board' => app(WorkReport::class)->board($this->centre($request), $this->me($request)),
            // Only roles that somebody has here.
            'choices' => array_values(StaffMember::query()->where('status', '<>', 'stopped')->get()->flatMap(fn (StaffMember $m): array => $m->roles)->unique()->map(fn (string $k): array => ['key' => $k, 'title' => $this->roles->title($k)])->sortBy('title')->all()),
        ]);
    }

    public function mine(Request $request): Response
    {
        $this->open($request, null);

        return Inertia::render('centre/MyWork', [...$this->frame($request), 'work' => app(WorkReport::class)->mine($this->centre($request), $this->me($request))]);
    }

    /** Asked for oneself. With a person: written down by whoever looks after people. */
    public function store(Request $request, PeopleWorkRules $rules): RedirectResponse
    {
        $me = $this->me($request);
        $this->open($request, $request->filled('person') ? Ability::LookAfterPeople : null);
        $said = $request->validate([
            'key' => ['required', 'uuid'], 'person' => ['nullable', 'uuid'], 'kind' => ['required', Rule::in(array_keys($rules->leave['kinds']))], 'first' => ['required', 'date_format:Y-m-d'], 'last' => ['required', 'date_format:Y-m-d'], 'words' => ['nullable', 'string', 'max:200'],
        ], ['kind.*' => 'Choose what it is.', 'first.*' => 'Choose the first day.', 'last.*' => 'Choose the last day.', 'person.*' => 'Choose a person.', 'words.*' => 'Keep it under 200 letters.']);
        $of = isset($said['person']) ? StaffMember::query()->where('status', '<>', 'stopped')->findOrFail((string) $said['person']) : $me;
        $leave = app(LeaveDesk::class)->write($of, $said['kind'], $said['first'], $said['last'], str($said['words'] ?? '')->squish()->toString(), $said['key'], $this->centre($request), $me);

        if ($leave->state !== 'yes') {
            return to_route('centre.mine')->with('message', $this->done('You have asked', 'You get a message when there is an answer. Until then the days are not free.'));
        }

        return $this->afterYes($leave, $request);
    }

    public function answer(Request $request): RedirectResponse
    {
        $this->open($request, Ability::LookAfterPeople);
        $said = $request->validate(['yes' => ['required', 'boolean'], 'days' => ['nullable', 'integer', 'between:0,400'], 'words' => ['nullable', 'string', 'max:200'], 'proof' => ['boolean']], ['days.*' => 'Type a number of days.', 'words.*' => 'Keep it under 200 letters.']);
        $leave = $this->leave($request);
        app(LeaveDesk::class)->answer($leave, (bool) $said['yes'], isset($said['days']) ? (int) $said['days'] : null, str($said['words'] ?? '')->squish()->toString(), (bool) ($said['proof'] ?? false), $this->centre($request), $this->me($request));

        return $said['yes'] ? $this->afterYes($leave->refresh(), $request) : to_route('centre.work')->with('message', $this->done('Answered', 'The person gets a message.'));
    }

    public function back(Request $request): RedirectResponse
    {
        $this->open($request, null);
        app(LeaveDesk::class)->back($this->leave($request), $this->centre($request), $this->me($request));

        return back()->with('message', $this->done('Taken back', 'The days can be booked again. What a colleague took over, stays with the colleague.'));
    }

    public function proof(Request $request): RedirectResponse
    {
        $this->open($request, Ability::LookAfterPeople);
        app(LeaveDesk::class)->proof($this->leave($request), $this->me($request));

        return to_route('centre.work')->with('message', $this->done('Written down', 'We keep that you saw a paper, not what stands on it.'));
    }

    public function cover(Request $request): Response
    {
        $this->open($request, Ability::LookAfterPeople);
        $leave = $this->leave($request);
        abort_unless($leave->state === 'yes', 404);

        return $this->page($request, $leave->person, $leave->first_day, $leave->last_day, "/centre/work/leaves/{$leave->id}/cover");
    }

    public function leaving(Request $request): Response
    {
        $this->open($request, Ability::LookAfterPeople);
        [$of, $first, $last] = $this->afterwards($request);

        return $this->page($request, $of, $first, $last, "/centre/work/people/{$of->id}/cover");
    }

    public function give(Request $request): RedirectResponse
    {
        $this->open($request, Ability::LookAfterPeople);
        $leave = $this->leave($request);
        abort_unless($leave->state === 'yes', 404);
        $result = $this->handed($request, $leave->person, $leave->first_day, $leave->last_day);
        $result['given'] > 0 && $leave->update(['cover_id' => $request->string('to')->toString()]);

        return to_route('centre.work.cover', $leave->id)->with('message', $this->words($result));
    }

    public function giveLeaving(Request $request): RedirectResponse
    {
        $this->open($request, Ability::LookAfterPeople);
        [$of, $first, $last] = $this->afterwards($request);

        return to_route('centre.work.leaving', $of->id)->with('message', $this->words($this->handed($request, $of, $first, $last)));
    }

    public function dates(Request $request): RedirectResponse
    {
        $this->open($request, Ability::LookAfterPeople);
        $said = $request->validate(['started' => ['nullable', 'date_format:Y-m-d'], 'last' => ['nullable', 'date_format:Y-m-d'], 'week' => ['required', 'integer', 'between:1,7'], 'yearly' => ['required', 'integer', 'between:0,60']], ['started.*' => 'Choose the day.', 'last.*' => 'Choose the day.', 'week.*' => 'From 1 to 7 days.', 'yearly.*' => 'From 0 to 60 days.']);
        app(TrainingDesk::class)->dates($this->member($request), ['started' => $said['started'] ?? null, 'last' => $said['last'] ?? null, 'week' => (int) $said['week'], 'yearly' => (int) $said['yearly']], $this->country($request), $this->me($request));

        return to_route('centre.work')->with('message', $this->done('Saved', isset($said['last']) ? 'The day after the last day, access stops by itself. Give the open work to a colleague before.' : 'The days of leave are counted from the first day.'));
    }

    public function paper(Request $request, PaperDesk $desk, SafetyRules $rules): RedirectResponse
    {
        $this->open($request, Ability::LookAfterPeople);
        $said = $request->validate([
            'kind' => ['required', Rule::in($rules->papers('person'))], 'title' => ['nullable', 'required_if:kind,other', 'string', 'max:120'], 'number' => ['required', 'string', 'max:60'], 'ends' => ['required', 'date_format:Y-m-d'],
        ], ['kind.*' => 'Choose which paper.', 'title.*' => 'Type the name of the paper.', 'number.*' => 'Type the number.', 'ends.*' => 'Choose the last day.']);
        $desk->add($this->member($request), $said['kind'], $said['kind'] === 'other' ? ($said['title'] ?? null) : null, $said['number'], $said['ends'], $this->me($request));

        return to_route('centre.work')->with('message', $this->done('Saved', 'We remind you and the person 60, 30 and 7 days before it ends.'));
    }

    public function training(Request $request): RedirectResponse
    {
        $this->open($request, Ability::LookAfterPeople);
        $said = $request->validate(['id' => ['nullable', 'uuid'], 'title' => ['required', 'string', 'min:3', 'max:80'], 'months' => ['nullable', 'integer', 'between:1,120'], 'roles' => ['array'], 'roles.*' => ['string', Rule::in($this->roles->roleKeysOf($this->centre($request)->package))]], ['title.*' => 'Type the name of the training.', 'months.*' => 'From 1 to 120 months.', 'roles.*' => 'Choose from the list.']);
        app(TrainingDesk::class)->save(isset($said['id']) ? Training::query()->findOrFail((string) $said['id']) : null, str($said['title'])->squish()->toString(), isset($said['months']) ? (int) $said['months'] : null, array_values($said['roles'] ?? []), $this->me($request));

        return to_route('centre.work')->with('message', $this->done('On the list', 'You see at once who still has to do it.'));
    }

    public function starter(Request $request): RedirectResponse
    {
        $this->open($request, Ability::LookAfterPeople);
        app(TrainingDesk::class)->starter($this->me($request));

        return to_route('centre.work')->with('message', $this->done('A first list is there', 'Change it so it fits your centre.'));
    }

    public function trainingOff(Request $request): RedirectResponse
    {
        $this->open($request, Ability::LookAfterPeople);
        app(TrainingDesk::class)->off(Training::query()->findOrFail($this->named($request, 'training')), $this->me($request));

        return to_route('centre.work')->with('message', $this->done('Off the list', 'Who did it before, stays written down.'));
    }

    public function learned(Request $request): RedirectResponse
    {
        $this->open($request, Ability::LookAfterPeople);
        $said = $request->validate(['people' => ['required', 'array', 'min:1', 'max:200'], 'people.*' => ['uuid'], 'day' => ['required', 'date_format:Y-m-d'], 'proof' => ['required', 'string', 'min:3', 'max:200']], ['people.*' => 'Choose who did it.', 'day.*' => 'Choose the day.', 'proof.*' => 'Write who gave it, or the number of the certificate.']);
        $n = app(TrainingDesk::class)->learned(Training::query()->where('active', true)->findOrFail($this->named($request, 'training')), array_values($said['people']), $said['day'], str($said['proof'])->squish()->toString(), $this->country($request), $this->me($request));

        return to_route('centre.work')->with('message', $this->done($n === 1 ? 'Written down for 1 person' : "Written down for {$n} people", 'We remind each of them 30 days before it ends.'));
    }

    public function mistake(Request $request): RedirectResponse
    {
        $this->open($request, Ability::LookAfterPeople);
        app(TrainingDesk::class)->mistake(Learned::query()->findOrFail($this->named($request, 'line')), $this->me($request));

        return to_route('centre.work')->with('message', $this->done('Taken off', 'It stays in the log.'));
    }

    private function afterYes(StaffLeave $leave, Request $request): RedirectResponse
    {
        if (! $this->me($request)->may(Ability::LookAfterPeople)) {
            return to_route('centre.mine')->with('message', $this->done('Written down', 'These days are free.'));
        }

        $open = count(app(HandOver::class)->lines($leave->person, $leave->first_day, $leave->last_day, $this->country($request), $this->me($request)));

        return $open === 0 ? to_route('centre.work')->with('message', $this->done('Written down', 'Nothing is planned in these days.'))
            : to_route('centre.work.cover', $leave->id)->with('message', $this->done('Written down', 'Now choose who takes over what is planned.'));
    }

    private function page(Request $request, StaffMember $of, string $first, string $last, string $path): Response
    {
        return Inertia::render('centre/WorkCover', [...$this->frame($request), 'cover' => app(WorkReport::class)->cover($of, $first, $last, $this->country($request), $this->me($request)), 'path' => $path]);
    }

    /** @return array{given: int, stopped: list<string>} */
    private function handed(Request $request, StaffMember $of, string $first, string $last): array
    {
        $said = $request->validate(['to' => ['required', 'uuid'], 'ids' => ['required', 'array', 'min:1', 'max:800'], 'ids.*' => ['uuid']], ['to.*' => 'Choose a colleague.', 'ids.*' => 'Choose at least one line.']);

        return app(HandOver::class)->give($of, $first, $last, array_values($said['ids']), $said['to'], $this->centre($request), $this->me($request));
    }

    /**
     * @param  array{given: int, stopped: list<string>}  $result
     * @return array{kind: string, title: string, text: string}
     */
    private function words(array $result): array
    {
        $title = $result['given'] === 1 ? '1 line is given' : "{$result['given']} lines are given";

        return $result['stopped'] === [] ? $this->done($title, 'The colleague gets a message. Patients hear that another person sees them.')
            : ['kind' => 'stopped', 'title' => $title.', '.count($result['stopped']).' could not', 'text' => implode(' ', array_slice($result['stopped'], 0, 3)).' Choose another colleague, or call the patient.'];
    }

    /** @return array{StaffMember, string, string} */
    private function afterwards(Request $request): array
    {
        $of = $this->member($request);
        $last = StaffWork::query()->where('staff_member_id', $of->id)->value('last_on') ?? abort(404);

        return [$of, app(WorkReport::class)->after($last), $this->country($request)->today()->addYear()->toDateString()];
    }

    private function leave(Request $request): StaffLeave
    {
        return StaffLeave::query()->with('person')->findOrFail($this->named($request, 'leave'));
    }

    private function member(Request $request): StaffMember
    {
        return StaffMember::query()->findOrFail($this->named($request, 'member'));
    }

    private function country(Request $request): Country
    {
        return Country::of($this->centre($request)->country);
    }

    private function open(Request $request, ?Ability $ability): void
    {
        $ability === null || $this->allow($request, $ability);
        abort_unless(app(Updates::class)->has(LeaveDesk::UPDATE, $this->centre($request)), 404);
    }
}
