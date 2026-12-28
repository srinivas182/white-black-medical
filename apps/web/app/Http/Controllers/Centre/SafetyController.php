<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Access\Ability;
use App\Bills\BillSettings;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Inspections\InspectionReport;
use App\Patients\Patient;
use App\Quality\QualityReport;
use App\Quality\TaskDesk;
use App\Safety\Incident;
use App\Safety\IncidentDesk;
use App\Safety\LookFlag;
use App\Safety\LookWatch;
use App\Safety\NoticeDesk;
use App\Safety\PaperDesk;
use App\Safety\SafetyReport;
use App\Safety\SafetyRules;
use App\Safety\WorkPaper;
use App\Updates\Updates;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Incidents, notices, unusual looks and papers that end. */
final class SafetyController extends CentreController
{
    use ReportsIncidents;

    public function index(Request $request, SafetyReport $report): Response
    {
        $this->allow($request, Ability::ReportIncident);

        return Inertia::render('centre/Safety', [
            ...$this->frame($request), ...$report->page($this->me($request)),
            // Null: not here, or nothing for this person.
            'inspections' => app(InspectionReport::class)->short($this->me($request), $this->centre($request)),
            'team' => $this->me($request)->may(Ability::HandleSafety) ? StaffMember::query()->where('status', '<>', 'stopped')->oldest()->get()->map(fn (StaffMember $m): array => ['id' => $m->id, 'name' => $m->name])->all() : [],
        ]);
    }

    public function create(Request $request): Response
    {
        $this->allow($request, Ability::ReportIncident);
        $id = $request->string('patient')->toString();
        $patient = $id !== '' && $this->me($request)->may(Ability::SeePatients) ? Patient::query()->find($id) : null;

        return Inertia::render('centre/Report', [...$this->frame($request), 'today' => now(Country::zone())->toDateString(), 'patient' => $patient === null ? null : ['id' => $patient->id, 'name' => $patient->name()], 'kind' => $request->string('kind')->toString()]);
    }

    public function store(Request $request, IncidentDesk $desk, SafetyRules $rules): RedirectResponse
    {
        $made = $this->reportIncident($request, $desk, $rules);

        return ($made->reported_by === null ? to_route('centre.safety') : to_route('centre.incident', $made->id))->with('message', $this->done('Thank you for telling us', $made->reported_by === null ? 'Your name is not kept. It has number '.$made->number.'.' : 'It has number '.$made->number.'. You can see here what happens with it.'));
    }

    public function show(Request $request, string $incident, SafetyReport $report): Response
    {
        $found = Incident::query()->findOrFail($incident);
        abort_unless($found->reported_by === $this->me($request)->id || $this->me($request)->may(Ability::HandleSafety), 404);

        return Inertia::render('centre/Incident', [...$this->frame($request), 'incident' => $report->incident($found, $this->me($request)), 'extra' => $this->me($request)->may(Ability::HandleSafety) && app(Updates::class)->has(TaskDesk::UPDATE, $this->centre($request)) ? app(QualityReport::class)->incident($found, $this->centre($request), $this->me($request)) : null, 'letter' => ['centre' => $this->frame($request)['centre']['name'], 'address' => BillSettings::current()->address ?? '']]);
    }

    public function step(Request $request, string $incident, string $step, IncidentDesk $desk): RedirectResponse
    {
        $found = $this->lead($request, $incident);
        $note = trim($request->validate(['note' => ['nullable', 'string', 'max:500']], ['note.*' => 'Use at most 500 letters.'])['note'] ?? '');
        $desk->done($found->steps()->findOrFail($step), $note, $this->me($request));

        return $this->to($incident, 'Done', 'With your name and the time.');
    }

    public function addStep(Request $request, string $incident, IncidentDesk $desk): RedirectResponse
    {
        $data = $request->validate(['title' => ['required', 'string', 'max:300'], 'due' => ['required', 'date_format:Y-m-d', 'after_or_equal:today']], ['title.*' => 'Say what has to be done.', 'due.*' => 'Choose a day from today on.']);
        $desk->addStep($this->lead($request, $incident), trim($data['title']), Carbon::parse($data['due'], Country::zone())->setTime(17, 0), $this->me($request));

        return $this->to($incident, 'Added', 'It stands with the other steps.');
    }

    public function write(Request $request, string $incident, IncidentDesk $desk): RedirectResponse
    {
        $words = trim($request->validate(['words' => ['required', 'string', 'max:2000']], ['words.*' => 'Write something first.'])['words']);
        $desk->write($this->lead($request, $incident), $words, $this->me($request));

        return $this->to($incident, 'Written down', 'A line can be added, never changed.');
    }

    public function level(Request $request, string $incident, IncidentDesk $desk): RedirectResponse
    {
        $data = $request->validate(['level' => ['required', 'integer', 'between:1,4'], 'why' => ['required', 'string', 'max:300']], ['level.*' => 'Choose a level.', 'why.*' => 'Say why.']);
        $desk->setLevel($this->lead($request, $incident), (int) $data['level'], trim($data['why']), $this->me($request));

        return $this->to($incident, 'The level is changed', 'A serious one can have more steps.');
    }

    public function close(Request $request, string $incident, IncidentDesk $desk): RedirectResponse
    {
        $learned = trim($request->validate(['learned' => ['required', 'string', 'min:10', 'max:2000']], ['learned.*' => 'Say in a sentence what you changed or learned.'])['learned']);
        $desk->close($this->lead($request, $incident), $learned, $this->me($request));

        return $this->to($incident, 'Closed', 'Tell your team what you learned.');
    }

    public function again(Request $request, string $incident, IncidentDesk $desk): RedirectResponse
    {
        $why = trim($request->validate(['why' => ['required', 'string', 'max:300']], ['why.*' => 'Say why.'])['why']);
        $desk->openAgain($this->lead($request, $incident), $why, $this->me($request));

        return $this->to($incident, 'It is open again', 'Go on where you stopped.');
    }

    public function notice(Request $request, string $notice, NoticeDesk $desk, SafetyReport $report): Response
    {
        return Inertia::render('centre/Notice', [...$this->frame($request), 'notice' => $report->notice($this->noticeFor($request, $notice, $desk), $this->me($request))]);
    }

    public function answered(Request $request, string $notice, NoticeDesk $desk): RedirectResponse
    {
        $this->answerNotice($request, $notice, $desk);

        return to_route('centre.notice', $notice)->with('message', $this->done('Thank you', 'The sender sees that your centre has answered.'));
    }

    public function look(Request $request, string $flag, LookWatch $watch): RedirectResponse
    {
        $this->allow($request, Ability::HandleSafety);
        $data = $request->validate(['fine' => ['required', 'boolean'], 'note' => ['required', 'string', 'max:300']], ['note.*' => 'Say what the person told you.']);
        $made = $watch->check(LookFlag::query()->findOrFail($flag), (bool) $data['fine'], trim($data['note']), $this->me($request));

        return $made === null ? to_route('centre.safety')->with('message', $this->done('There was a reason', 'It is written down with your name.')) : to_route('centre.incident', $made->id)->with('message', $this->done('It is an incident now', 'These are the steps after a privacy breach.'));
    }

    public function paper(Request $request, PaperDesk $desk, SafetyRules $rules): RedirectResponse
    {
        $this->allow($request, Ability::HandleSafety);
        $who = $request->string('person')->toString() === '' ? 'centre' : 'person';
        $data = $request->validate([
            'person' => ['nullable', 'uuid'], 'kind' => ['required', Rule::in($rules->papers($who))], 'title' => ['nullable', 'required_if:kind,other', 'string', 'max:120'], 'number' => ['required', 'string', 'max:60'],
            'ends' => ['required', 'date_format:Y-m-d', 'after:'.now()->subYears(5)->toDateString(), 'before:'.now()->addYears(20)->toDateString()],
        ], ['kind.*' => 'Choose which paper it is.', 'title.*' => 'Type the name of the paper.', 'number.*' => 'Type the number on it.', 'ends.*' => 'Type the last day it is good.']);
        $of = $who === 'centre' ? null : StaffMember::query()->whereKey($data['person'])->firstOrFail();
        $desk->add($of, $data['kind'], $data['kind'] === 'other' ? trim($data['title']) : null, trim($data['number']), $data['ends'], $this->me($request));

        return to_route('centre.safety')->with('message', $this->done('Saved', 'We remind you 60, 30 and 7 days before it ends.'));
    }

    public function removePaper(Request $request, string $paper, PaperDesk $desk): RedirectResponse
    {
        $this->allow($request, Ability::HandleSafety);
        $desk->remove(WorkPaper::query()->where('gone', false)->findOrFail($paper), $this->me($request));

        return to_route('centre.safety')->with('message', $this->done('Off the list', 'It stays in the log.'));
    }

    private function lead(Request $request, string $id): Incident
    {
        $this->allow($request, Ability::HandleSafety);

        return Incident::query()->findOrFail($id);
    }

    private function to(string $incident, string $title, string $text): RedirectResponse
    {
        return to_route('centre.incident', $incident)->with('message', $this->done($title, $text));
    }
}
