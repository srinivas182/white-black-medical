<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Access\Ability;
use App\Activity\ActivityLog;
use App\Inspections\FileCopy;
use App\Inspections\FindingDesk;
use App\Inspections\Inspection;
use App\Inspections\InspectionDesk;
use App\Inspections\InspectionFile;
use App\Inspections\InspectionFinding;
use App\Inspections\InspectionRecords;
use App\Inspections\InspectionReport;
use App\Inspections\InspectionRules;
use App\Look\Looks;
use App\Patients\Patient;
use App\Refusal;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Inspectors: who is let in, what they see, what they found, and how it is repaired. */
final class InspectionsController extends CentreController
{
    /** Also for somebody who only has a finding to repair. */
    public function index(Request $request): Response
    {
        $this->here($request);
        $me = $this->me($request);
        $me->may(Ability::SeeInspections) || app(InspectionReport::class)->short($me, $this->centre($request)) !== null || abort(403);

        return Inertia::render('centre/Inspections', [...$this->frame($request), 'page' => app(InspectionReport::class)->board($this->centre($request), $me)]);
    }

    public function create(Request $request): Response
    {
        $this->keeps($request);

        return Inertia::render('centre/InspectionNew', [...$this->frame($request), 'page' => app(InspectionReport::class)->form($this->centre($request))]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->keeps($request);
        $rules = app(InspectionRules::class);
        $said = $request->validate([
            'office' => ['required', Rule::in([...array_keys($rules->offices($this->centre($request)->country)), 'other'])], 'officeName' => ['nullable', 'required_if:office,other', 'string', 'max:120'], 'law' => ['nullable', 'required_if:office,other', 'string', 'max:160'], 'why' => ['required', 'string', 'min:5', 'max:300'],
            'name' => ['required', 'string', 'min:3', 'max:80'], 'card' => ['required', 'string', 'min:2', 'max:60'], 'letter' => ['nullable', 'string', 'max:60'], 'letterOn' => ['nullable', 'date_format:Y-m-d'], 'called' => ['boolean'], 'seen' => ['accepted'],
            'subjects' => ['array'], 'subjects.*' => ['distinct', Rule::in(array_keys($rules->subjects))], 'recordsFrom' => ['required', 'date_format:Y-m-d'], 'recordsUntil' => ['required', 'date_format:Y-m-d', 'after_or_equal:recordsFrom'], 'from' => ['required', 'date_format:Y-m-d'], 'until' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
        ], ['office.*' => 'Choose the office.', 'officeName.*' => 'Write the name of the office.', 'law.*' => 'Which law does the letter name?', 'why.*' => 'Write why the inspector comes.', 'name.*' => 'Write the name as it stands on the card.', 'card.*' => 'Write the number of the card or certificate.', 'seen.*' => 'First look at the card and the letter.', 'subjects.*' => 'Choose from the list.', 'recordsFrom.*' => 'Choose the first day.', 'recordsUntil.*' => 'Choose a day after the first one.', 'from.*' => 'Choose the first day.', 'until.*' => 'Choose a day after the first one.']);
        $plain = fn (string $k): string => str((string) ($said[$k] ?? ''))->squish()->toString();
        $made = app(InspectionDesk::class)->open(['office' => $said['office'], 'officeName' => $plain('officeName'), 'law' => $plain('law'), 'why' => $plain('why'), 'name' => $plain('name'), 'card' => $plain('card'), 'letter' => $plain('letter'), 'letterOn' => (string) ($said['letterOn'] ?? ''), 'called' => $request->boolean('called'), 'subjects' => array_values($said['subjects'] ?? []), 'recordsFrom' => $said['recordsFrom'], 'recordsUntil' => $said['recordsUntil'], 'from' => $said['from'], 'until' => $said['until']], $this->centre($request), $this->me($request));

        return $this->to($made->id, 'Written down', 'Now you can open a page for the inspector. Or show the lists yourself.');
    }

    public function show(Request $request): Response
    {
        $this->sees($request);
        $i = Inspection::query()->findOrFail($this->named($request, 'inspection'));

        return Inertia::render('centre/Inspection', [...$this->frame($request), 'page' => app(InspectionReport::class)->one($i, $this->centre($request), $this->me($request)), 'fresh' => $request->session()->get('inspector_door')]);
    }

    /** What the inspector has on the page. The centre sees the same list before. */
    public function sheet(Request $request, string $inspection, string $subject): Response
    {
        $this->sees($request);
        $i = Inspection::query()->findOrFail($this->named($request, 'inspection'));
        isset(app(InspectionRules::class)->subjects[$subject]) || abort(404);

        return Inertia::render('InspectorSheet', ['sheet' => [...app(InspectionRecords::class)->sheet($subject, $i, $this->centre($request)), 'from' => $i->records_from, 'until' => $i->records_until, 'centre' => app(Looks::class)->of($this->centre($request))->name(), 'look' => app(Looks::class)->of($this->centre($request))->front()], 'back' => route('centre.inspection', $i->id, false)]);
    }

    public function answerPaper(Request $request): Response
    {
        $this->sees($request);
        $i = Inspection::query()->findOrFail($this->named($request, 'inspection'));

        return Inertia::render('InspectionAnswer', ['paper' => app(InspectionReport::class)->paper($i, $this->centre($request)), 'back' => route('centre.inspection', $i->id, false)]);
    }

    public function door(Request $request): RedirectResponse
    {
        $this->keeps($request);
        $id = $this->named($request, 'inspection');

        return $this->to($id, 'The page is open', 'Copy the link and the code now. We show them once.')->with('inspector_door', app(InspectionDesk::class)->door($id, $this->centre($request), $this->me($request)));
    }

    public function stop(Request $request): RedirectResponse
    {
        $this->keeps($request);
        app(InspectionDesk::class)->stop($id = $this->named($request, 'inspection'), $this->me($request));

        return $this->to($id, 'The page is closed', 'Only the page. The inspector can still come and ask for the same.');
    }

    public function change(Request $request): RedirectResponse
    {
        $this->keeps($request);
        $said = $request->validate(['subjects' => ['array'], 'subjects.*' => ['distinct', Rule::in(array_keys(app(InspectionRules::class)->subjects))], 'until' => ['required', 'date_format:Y-m-d']], ['until.*' => 'Choose the last day.', 'subjects.*' => 'Choose from the list.']);
        app(InspectionDesk::class)->change($id = $this->named($request, 'inspection'), array_values($said['subjects'] ?? []), $said['until'], $this->centre($request), $this->me($request));

        return $this->to($id, 'Saved', 'It counts at once.');
    }

    public function report(Request $request): RedirectResponse
    {
        $this->keeps($request);
        app(InspectionDesk::class)->report($id = $this->named($request, 'inspection'), $this->day($request), $this->centre($request), $this->me($request));

        return $this->to($id, 'Written down', 'Type each finding, and say who repairs it.');
    }

    public function answered(Request $request): RedirectResponse
    {
        $this->keeps($request);
        app(InspectionDesk::class)->answered($id = $this->named($request, 'inspection'), $this->day($request), $this->centre($request), $this->me($request));

        return $this->to($id, 'Written down', 'Keep a copy of what you sent.');
    }

    public function close(Request $request): RedirectResponse
    {
        $this->keeps($request);
        app(InspectionDesk::class)->close($id = $this->named($request, 'inspection'), $this->me($request));

        return $this->to($id, 'The visit is over', 'Findings that are open go on here.');
    }

    public function want(Request $request): RedirectResponse
    {
        $this->keeps($request);
        $said = $request->validate(['number' => ['required', 'integer', 'min:1'], 'born' => ['required', 'date_format:Y-m-d'], 'parts' => ['required', 'array', 'min:1'], 'parts.*' => ['distinct', Rule::in(array_keys(app(InspectionRules::class)->parts))], 'from' => ['required', 'date_format:Y-m-d'], 'until' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'], 'why' => ['required', 'string', 'min:5', 'max:300'], 'named' => ['boolean'], 'quiet' => ['nullable', 'string', 'min:5', 'max:200']],
            ['number.*' => 'Type the file number.', 'born.*' => 'Type the birth date, so that it is the right file.', 'parts.*' => 'Choose at least one part.', 'from.*' => 'Choose the first day.', 'until.*' => 'Choose a day after the first one.', 'why.*' => 'Write which question this file answers.', 'quiet.*' => 'Write who asked you to wait, and why.']);
        // Two marks: one wrong digit must never show the file of somebody else.
        $patient = Patient::query()->where('file_number', (int) $said['number'])->first();
        $patient !== null && $patient->birth_date === $said['born'] || throw new Refusal('File number and birth date do not fit together. Look at both again.');
        app(InspectionDesk::class)->want($id = $this->named($request, 'inspection'), $patient->id, ['parts' => array_values($said['parts']), 'from' => $said['from'], 'until' => $said['until'], 'why' => trim($said['why']), 'named' => $request->boolean('named'), 'quiet' => $said['quiet'] ?? null], $this->me($request));

        return $this->to($id, 'Written down', 'Somebody who may read notes looks at it, and releases it.');
    }

    /** What would be shown, to be read before it is released. */
    public function file(Request $request): Response
    {
        $this->sees($request);
        $this->allow($request, Ability::ReadNotes);
        $f = InspectionFile::query()->whereIn('state', ['wanted', 'ready'])->findOrFail($this->named($request, 'dossier'));
        $body = app(InspectionDesk::class)->preview($f, $this->centre($request));
        app(ActivityLog::class)->centre($this->me($request), 'inspection.preview', ['number' => (string) Inspection::query()->findOrFail($f->inspection_id)->number], patientId: $f->patient_id);

        return Inertia::render('centre/InspectionFile', [...$this->frame($request), 'file' => ['id' => $f->id, 'inspection' => $f->inspection_id, 'number' => $f->number, 'state' => $f->state, 'why' => $f->why, 'named' => $f->named, 'body' => $body, 'seen' => InspectionDesk::print($body), 'private' => app(FileCopy::class)->tellsMuch($body)]]);
    }

    public function release(Request $request): RedirectResponse
    {
        $this->sees($request);
        $this->allow($request, Ability::ReadNotes);
        $said = $request->validate(['seen' => ['required', 'string', 'size:64'], 'looked' => ['accepted'], 'needed' => ['boolean']], ['looked.*' => 'Read it first, and then tick it.', 'seen.*' => 'Open the file again.']);

        return $this->to(app(InspectionDesk::class)->release($this->named($request, 'dossier'), $said['seen'], $request->boolean('needed'), $this->centre($request), $this->me($request)), 'Released', 'The inspector can read it now. The patient sees it in the own account.');
    }

    public function refuse(Request $request): RedirectResponse
    {
        $this->sees($request);
        $this->allow($request, Ability::ReadNotes);

        return $this->to(app(InspectionDesk::class)->refuse($this->named($request, 'dossier'), $this->me($request)), 'Not released', 'Talk to the inspector about it.');
    }

    public function takeAway(Request $request): RedirectResponse
    {
        $this->keeps($request);

        return $this->to(app(InspectionDesk::class)->takeAway($this->named($request, 'dossier'), $this->me($request)), 'Taken away', 'The inspector cannot open it any more.');
    }

    public function answer(Request $request): RedirectResponse
    {
        $this->keeps($request);
        $said = $request->validate(['words' => ['required', 'string', 'min:2', 'max:500']], ['words.*' => 'Write your answer.']);

        return $this->to(app(InspectionDesk::class)->answer($this->named($request, 'wish'), trim($said['words']), $this->me($request)), 'Answered', 'The inspector sees it on the page.');
    }

    /** Typed from a letter, or while the inspector speaks. */
    public function find(Request $request): RedirectResponse
    {
        $this->keeps($request);
        $said = $request->validate([...self::finding(), 'for' => ['nullable', 'uuid']], self::words());
        app(FindingDesk::class)->add($id = $this->named($request, 'inspection'), ['subject' => $said['subject'], 'weight' => $said['weight'], 'words' => trim($said['words']), 'due' => $said['due'], 'key' => $said['key'], 'for' => $said['for'] ?? null], $this->centre($request), $this->me($request));

        return $this->to($id, 'Written down', ($said['for'] ?? null) === null ? 'Now say who repairs it.' : 'The person gets a message.');
    }

    public function hand(Request $request): RedirectResponse
    {
        $this->keeps($request);
        $said = $request->validate(['for' => ['required', 'uuid'], 'due' => ['required', 'date_format:Y-m-d']], ['for.*' => 'Choose who repairs it.', 'due.*' => 'Choose the last day.']);

        return $this->to(app(FindingDesk::class)->hand($this->named($request, 'defect'), $said['for'], $said['due'], $this->centre($request), $this->me($request)), 'Saved', 'The person gets a message.');
    }

    public function repaired(Request $request): RedirectResponse
    {
        $this->here($request);
        $f = InspectionFinding::query()->findOrFail($this->named($request, 'defect'));
        $keeps = $this->me($request)->may(Ability::KeepInspections);
        $keeps || $f->for_id === $this->me($request)->id || abort(403);
        $said = $request->validate(['words' => ['required', 'string', 'min:5', 'max:500']], ['words.*' => 'Write what was done, and where one can see it.']);
        app(FindingDesk::class)->done($f->id, trim($said['words']), $keeps, $this->centre($request), $this->me($request));

        return ($this->me($request)->may(Ability::SeeInspections) ? to_route('centre.inspection', $f->inspection_id) : to_route('centre.inspections'))->with('message', $this->done('Repaired', 'Now somebody else looks at it.'));
    }

    public function judge(Request $request): RedirectResponse
    {
        $this->keeps($request);
        $said = $request->validate(['fine' => ['required', 'boolean'], 'words' => ['required', 'string', 'min:3', 'max:300']], ['words.*' => 'Write who says so, for example the letter with its day.']);

        return $this->to(app(FindingDesk::class)->judge($this->named($request, 'defect'), $request->boolean('fine'), trim($said['words']), $this->me($request)), 'Written down', $request->boolean('fine') ? 'This finding is closed.' : 'It is open again.');
    }

    /** @return array<string, list<mixed>> */
    public static function finding(): array
    {
        return ['subject' => ['required', Rule::in([...array_keys(app(InspectionRules::class)->subjects), 'other'])], 'weight' => ['required', Rule::in(array_keys(app(InspectionRules::class)->weights))], 'words' => ['required', 'string', 'min:5', 'max:1000'], 'due' => ['required', 'date_format:Y-m-d'], 'key' => ['required', 'uuid']];
    }

    /** @return array<string, string> */
    public static function words(): array
    {
        return ['subject.*' => 'Choose what it is about.', 'weight.*' => 'Choose how bad it is.', 'words.*' => 'Write what is not right.', 'due.*' => 'Choose the last day.', 'for.*' => 'Choose a person.'];
    }

    private function day(Request $request): string
    {
        return $request->validate(['on' => ['required', 'date_format:Y-m-d']], ['on.*' => 'Choose the day.'])['on'];
    }

    private function to(string $id, string $title, string $text): RedirectResponse
    {
        return to_route('centre.inspection', $id)->with('message', $this->done($title, $text));
    }

    private function sees(Request $request): void
    {
        $this->allow($request, Ability::SeeInspections);
        $this->here($request);
    }

    private function keeps(Request $request): void
    {
        $this->allow($request, Ability::KeepInspections);
        $this->here($request);
    }

    private function here(Request $request): void
    {
        abort_unless(app(InspectionDesk::class)->on($this->centre($request)), 404);
    }
}
