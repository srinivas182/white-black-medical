<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Access\Ability;
use App\Checks\ChecksRules;
use App\Checks\Marks;
use App\Checks\Risk;
use App\Country\Country;
use App\Patients\Patient;
use App\Quality\CheckList;
use App\Quality\CheckRound;
use App\Quality\InfectionAlarm;
use App\Quality\InfectionKind;
use App\Quality\InfectionWatch;
use App\Quality\LessonDesk;
use App\Quality\QualityReport;
use App\Quality\QualityRules;
use App\Quality\RoundDesk;
use App\Quality\TaskDesk;
use App\Safety\Incident;
use App\Updates\Updates;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Rounds, tasks, lessons and infections. */
final class QualityController extends CentreController
{
    public function index(Request $request, QualityReport $report): Response
    {
        $this->open($request, Ability::ReportIncident);

        return Inertia::render('centre/Quality', [...$this->frame($request), 'board' => $report->board($this->centre($request), $this->me($request))]);
    }

    public function newList(Request $request): Response
    {
        $this->open($request, Ability::HandleSafety);

        return Inertia::render('centre/QualityList', [...$this->frame($request), 'old' => null]);
    }

    public function editList(Request $request, string $list): Response
    {
        $this->open($request, Ability::HandleSafety);
        $one = CheckList::query()->findOrFail($list);

        return Inertia::render('centre/QualityList', [...$this->frame($request), 'old' => ['id' => $one->id, 'name' => $one->name, 'kind' => $one->kind, 'lines' => $one->lines, 'every' => $one->every, 'active' => $one->active]]);
    }

    public function saveList(Request $request, RoundDesk $desk, QualityRules $rules, ?string $list = null): RedirectResponse
    {
        $this->open($request, Ability::HandleSafety);
        $said = $request->validate(['name' => ['required', 'string', 'max:80'], 'kind' => ['required', 'in:ticks,hands'], 'lines' => ['array', 'max:'.$rules->number('lineMost')], 'lines.*' => ['nullable', 'string', 'max:160'], 'every' => ['required', 'integer', Rule::in($rules->every())], 'active' => ['boolean']], ['name.*' => 'Give the list a name.', 'kind.*' => 'Choose what you count.', 'lines.*' => 'Use at most '.$rules->number('lineMost').' lines, each up to 160 letters.', 'every.*' => 'Choose how often.']);
        $desk->list($list === null ? null : CheckList::query()->findOrFail($list), $this->plain($said['name']), $said['kind'], array_values(array_map(strval(...), $said['lines'] ?? [])), (int) $said['every'], $request->boolean('active', true));

        return to_route('centre.quality')->with('message', $this->done('Saved', 'Rounds that were done before stay as they were.'));
    }

    public function list(Request $request, string $list, QualityReport $report): Response
    {
        $this->open($request, Ability::LookAround);

        return Inertia::render('centre/QualityRound', [...$this->frame($request), 'page' => $report->list(CheckList::query()->findOrFail($list), $this->centre($request)), 'lead' => $lead = $this->me($request)->may(Ability::HandleSafety), 'colleagues' => $lead ? $report->team() : []]);
    }

    public function round(Request $request, RoundDesk $desk): RedirectResponse|JsonResponse
    {
        $this->open($request, Ability::LookAround);
        $said = $request->validate([
            'key' => ['required', 'uuid'], 'place' => ['required', 'string', 'max:60'], 'words' => ['nullable', 'string', 'max:1000'], 'ticks' => ['array', 'max:60'], 'ticks.*' => ['nullable', 'in:yes,no,none'],
            'notes' => ['array', 'max:60'], 'notes.*' => ['nullable', 'string', 'max:200'], 'photos' => ['array', 'max:'.app(ChecksRules::class)->number('photosMost')], 'photos.*' => ['file', 'max:'.(1024 * app(ChecksRules::class)->number('photoMb'))], 'clear' => [$request->hasFile('photos') ? 'accepted' : 'nullable'],
            'at' => ['nullable', 'date'], 'counts' => ['array', 'max:10'], 'counts.*.seen' => ['required', 'integer', 'between:0,200'], 'counts.*.good' => ['required', 'integer', 'between:0,200'],
        ], ['place.*' => 'Say where you looked.', 'ticks.*' => 'Say yes, no or not here.', 'counts.*' => 'Count between 0 and 200.', 'words.*' => 'Use at most 1000 letters.', 'notes.*' => 'Use at most 200 letters.', 'photos.*' => 'This photo is too large. Take it again.', 'clear.*' => 'Look at each photo: no person, no name, no paper of a patient. Then tick this.']);
        $list = $this->named($request, 'list');
        $made = $desk->round(CheckList::query()->findOrFail($list), $this->plain($said['place']), array_filter($said['ticks'] ?? [], is_string(...)), array_map(fn (array $c): array => ['seen' => (int) $c['seen'], 'good' => (int) $c['good']], $said['counts'] ?? []), trim($said['words'] ?? ''), $said['key'], $this->me($request), $this->points($request, $said['notes'] ?? []), $request->is('api/*') && isset($said['at']) ? Carbon::parse($said['at']) : null);

        if ($request->is('api/*')) {
            return response()->json(['good' => $made->good, 'seen' => $made->seen]);
        }

        return to_route('centre.quality.list', $list)->with('message', $this->done("{$made->good} of {$made->seen} are fine", $made->good === $made->seen ? 'Tell the team. It is good to hear.' : 'Give somebody a task for what was not fine.'));
    }

    public function task(Request $request, TaskDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::HandleSafety);
        $said = $request->validate(['key' => ['required', 'uuid'], 'title' => ['required', 'string', 'min:3', 'max:300'], 'who' => ['required', 'uuid'], 'due' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.$this->today($request)], 'about' => ['nullable', 'in:incident,round,alarm,risk'], 'of' => ['nullable', 'required_with:about', 'uuid'], 'line' => ['nullable', 'string', 'max:20'], 'photo' => ['boolean']], ['title.*' => 'Say what has to be done.', 'who.*' => 'Choose who does it.', 'due.*' => 'Choose a day from today on.']);
        $of = match ($said['about'] ?? null) {
            'incident' => ['incident_id' => Incident::query()->whereKey($said['of'])->firstOrFail()->id],
            'round' => ['round_id' => CheckRound::query()->whereKey($said['of'])->firstOrFail()->id, ...(isset($said['line']) ? ['line' => $said['line']] : [])],
            'risk' => ['risk_id' => Risk::query()->whereKey($said['of'])->firstOrFail()->id],
            'alarm' => ['alarm_id' => InfectionAlarm::query()->whereKey($said['of'])->firstOrFail()->id],
            default => [],
        };
        app(Marks::class)->on($this->centre($request)) && $request->boolean('photo') && $of['want_photo'] = true;
        $desk->give($of, $this->plain($said['title']), $said['who'], $said['due'], $said['key'], $this->centre($request), $this->me($request));

        return back()->with('message', $this->done('The task is given', 'The colleague gets a message. It stands under Quality until it is done.'));
    }

    public function taskDone(Request $request, TaskDesk $desk): RedirectResponse|JsonResponse
    {
        $this->open($request, Ability::ReportIncident);
        $with = app(Marks::class)->on($this->centre($request));
        $said = $request->validate(['note' => ['required', 'string', 'min:3', 'max:500'], 'picture' => ['nullable', 'file', 'max:'.(1024 * app(ChecksRules::class)->number('photoMb'))], 'clear' => [$with && $request->hasFile('picture') ? 'accepted' : 'nullable']],
            ['note.*' => 'Say in a few words what you did.', 'picture.*' => 'This photo is too large. Take it again.', 'clear.*' => 'Look at the photo: no person, no name, no paper of a patient. Then tick this.']);
        $file = $with ? $request->file('picture') : null;
        $desk->done($this->named($request, 'task'), $this->plain($said['note']), $this->me($request)->may(Ability::HandleSafety), $this->centre($request), $this->me($request), $file === null ? null : (string) $file->get());

        if ($request->is('api/*')) {
            return app(ChecksController::class)->pack($request);
        }

        return back()->with('message', $this->done('Done', 'In a month we ask if it helped.'));
    }

    public function helped(Request $request, string $task, TaskDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::HandleSafety);
        $yes = (bool) $request->validate(['yes' => ['required', 'boolean']])['yes'];
        $desk->helped($task, $yes, $this->me($request));

        return back()->with('message', $yes ? $this->done('Good', 'Tell the team, so that it stays like this.') : $this->done('Then it needs something else', 'Give a new task. What was tried stays written down.'));
    }

    public function why(Request $request, string $incident, LessonDesk $desk, QualityRules $rules): RedirectResponse
    {
        $this->open($request, Ability::HandleSafety);
        $said = $request->validate(['causes' => ['required', 'array', 'min:1'], 'causes.*' => ['string', Rule::in(array_keys($rules->causes()))]], ['causes.*' => 'Choose at least one.', 'causes.required' => 'Choose at least one.']);
        $desk->why(Incident::query()->findOrFail($incident), array_values($said['causes']), $this->me($request));

        return back()->with('message', $this->done('Written down', 'Look below if it happened before for the same reason.'));
    }

    public function tell(Request $request, LessonDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::HandleSafety);
        $said = $request->validate(['key' => ['required', 'uuid'], 'incident' => ['nullable', 'uuid'], 'title' => ['required', 'string', 'min:3', 'max:120'], 'words' => ['required', 'string', 'min:10', 'max:2000'], 'nameless' => ['accepted']], ['title.*' => 'Give it a short title.', 'words.*' => 'Say what happened and what we do now, in a sentence or two.', 'nameless.*' => 'Read it once more, then tick the box.']);
        $desk->tell(isset($said['incident']) ? Incident::query()->whereKey($said['incident'])->firstOrFail() : null, $this->plain($said['title']), trim($said['words']), $said['key'], $this->me($request));

        return back()->with('message', $this->done('The team can read it', 'You see how many have read it, not who.'));
    }

    public function read(Request $request, string $lesson, LessonDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::ReportIncident);
        $desk->read($lesson, $this->me($request));

        return back()->with('message', $this->done('Thank you', 'Ask if something in it does not work in your room.'));
    }

    public function untell(Request $request, string $lesson, LessonDesk $desk): RedirectResponse
    {
        $this->open($request, Ability::HandleSafety);
        $desk->takeBack($lesson);

        return back()->with('message', $this->done('Taken back', 'Nobody sees it any more.'));
    }

    public function infections(Request $request, QualityReport $report): Response
    {
        $this->open($request, $this->me($request)->may(Ability::SeeInfections) ? Ability::SeeInfections : Ability::HandleSafety);
        $patient = $request->string('patient')->toString();
        $one = str($patient)->isUuid() && $this->me($request)->may(Ability::SeePatients) ? Patient::query()->find($patient) : null;

        return Inertia::render('centre/Infections', [...$this->frame($request), 'board' => $report->infections($this->centre($request), $this->me($request)), 'chosen' => $one === null ? null : ['id' => $one->id, 'name' => $one->name(), 'number' => $one->file_number]]);
    }

    public function kind(Request $request, InfectionWatch $watch, QualityRules $rules, ?string $kind = null): RedirectResponse
    {
        $this->open($request, Ability::HandleSafety);
        $said = $request->validate(['name' => ['required', 'string', 'max:80'], 'least' => ['required', 'integer', 'between:1,50'], 'days' => ['required', 'integer', 'between:1,60'], 'report' => ['required', 'integer', Rule::in($rules->report())], 'looked' => ['accepted'], 'active' => ['boolean']], ['name.*' => 'Type the name, as your team says it.', 'least.*' => 'Choose between 1 and 50.', 'days.*' => 'Choose between 1 and 60 days.', 'report.*' => 'Choose what the official list says.', 'looked.*' => 'Look at the official list, then tick the box.']);
        $watch->kind($kind === null ? null : InfectionKind::query()->findOrFail($kind), ['name' => $this->plain($said['name']), 'least' => (int) $said['least'], 'days' => (int) $said['days'], 'report' => (int) $said['report'], 'active' => $request->boolean('active', true)]);

        return to_route('centre.infections')->with('message', $this->done('Saved', 'It counts from now on. What stands on the list stays as it was.'));
    }

    public function add(Request $request, InfectionWatch $watch, QualityRules $rules): RedirectResponse
    {
        $this->open($request, Ability::SeeInfections);
        $said = $request->validate([
            'key' => ['required', 'uuid'], 'kind' => ['required', 'uuid'], 'who' => ['required', 'in:patient,staff,visitor'], 'file' => ['nullable', 'required_if:who,patient', 'integer', 'min:1', 'max:2000000000'], 'began' => ['required', 'date_format:Y-m-d', 'after:'.now()->subYear()->toDateString()],
            'sure' => ['required', 'boolean'], 'from' => ['required', Rule::in($rules->from())], 'place' => ['nullable', 'string', 'max:60'], 'apart' => ['boolean'], 'words' => ['nullable', 'string', 'max:500'],
        ], ['kind.*' => 'Choose which infection.', 'who.*' => 'Choose who has it.', 'file.*' => 'Type the number of the file.', 'began.*' => 'Choose the day when it began.', 'sure.*' => 'Say if a doctor or a laboratory has said so.', 'from.*' => 'Say where it probably came from.', 'place.*' => 'Use at most 60 letters.', 'words.*' => 'Use at most 500 letters.']);
        $patient = $said['who'] === 'patient' ? Patient::query()->where('file_number', $said['file'])->first() : null;
        $said['who'] === 'patient' && $patient === null && throw ValidationException::withMessages(['file' => 'There is no file with this number.']);
        $made = $watch->add(['kind_id' => $said['kind'], 'who' => $said['who'], 'patient_id' => $patient?->id, 'began_on' => $said['began'], 'sure' => (bool) $said['sure'], 'from' => $said['from'], 'place' => $this->plain($said['place'] ?? ''), 'apart' => $request->boolean('apart'), 'words' => trim($said['words'] ?? '')], $said['key'], $this->centre($request), $this->me($request));

        return to_route('centre.infections')->with('message', $made->report > 0 ? $this->done('On the list. Now report it', 'This one has to go to the authority. We do not send it: do it on the official page, then write it down here.') : $this->done('On the list', 'We tell the lead when there are more than usual.'));
    }

    public function reported(Request $request, string $infection, InfectionWatch $watch): RedirectResponse
    {
        $this->open($request, Ability::SeeInfections);
        $said = $request->validate(['number' => ['nullable', 'string', 'max:60'], 'sent' => ['accepted']], ['sent.*' => 'Report it on the official page first, then tick the box.', 'number.*' => 'Use at most 60 letters.']);
        $watch->reported($infection, $this->plain($said['number'] ?? ''), $this->me($request));

        return to_route('centre.infections')->with('message', $this->done('Written down', 'With your name and the time.'));
    }

    public function end(Request $request, string $infection, InfectionWatch $watch): RedirectResponse
    {
        $this->open($request, Ability::SeeInfections);
        $watch->end($infection, (bool) $request->validate(['wrong' => ['required', 'boolean']])['wrong'], $this->today($request));

        return to_route('centre.infections')->with('message', $this->done('Closed', 'It stays in the numbers, unless it was something else.'));
    }

    public function closeAlarm(Request $request, string $alarm, InfectionWatch $watch): RedirectResponse
    {
        $this->open($request, Ability::HandleSafety);
        $words = trim($request->validate(['words' => ['required', 'string', 'min:10', 'max:1000']], ['words.*' => 'Say in a sentence what you found and did.'])['words']);
        $watch->closeAlarm($alarm, $words, $this->me($request));

        return to_route('centre.infections')->with('message', $this->done('Closed', 'A new one begins when there are more than usual again.'));
    }

    /**
     * Words and a photo for each line, only when the centre has it.
     *
     * @param  array<array-key, mixed>  $notes
     * @return array<string, array{words: string, file: ?string}>
     */
    private function points(Request $request, array $notes): array
    {
        if (! app(Marks::class)->on($this->centre($request))) {
            return [];
        }

        $files = array_filter((array) $request->file('photos', []), fn (mixed $f): bool => $f instanceof UploadedFile);
        $points = [];

        foreach (array_unique([...array_keys($notes), ...array_keys($files)]) as $key) {
            $words = is_string($notes[$key] ?? null) ? $this->plain($notes[$key]) : '';
            $file = isset($files[$key]) ? (string) $files[$key]->get() : null;
            $words === '' && $file === null || $points[(string) $key] = ['words' => $words, 'file' => $file];
        }

        return $points;
    }

    private function open(Request $request, Ability $ability): void
    {
        abort_unless(app(Updates::class)->has(TaskDesk::UPDATE, $this->centre($request)), 404);
        $this->allow($request, $ability);
    }

    private function plain(string $words): string
    {
        return str($words)->squish()->toString();
    }

    private function today(Request $request): string
    {
        return Country::of($this->centre($request)->country)->today()->toDateString();
    }
}
