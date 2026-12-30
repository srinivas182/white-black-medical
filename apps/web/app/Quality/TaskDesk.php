<?php

declare(strict_types=1);

namespace App\Quality;

use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Checks\Marks;
use App\Checks\PolicyReport;
use App\Checks\TaskLine;
use App\Country\Country;
use App\Look\Looks;
use App\Messages\Messenger;
use App\Refusal;
use App\Safety\Incident;
use App\Safety\IncidentLine;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Gives somebody something to change, until a day. Later we ask if it helped. */
final readonly class TaskDesk
{
    public const string UPDATE = 'quality';

    public function __construct(private QualityRules $rules, private Messenger $messenger, private Looks $looks, private Marks $marks) {}

    /** @param  array{incident_id?: string, round_id?: string, alarm_id?: string, risk_id?: string, practice_id?: string, pilot_id?: string, line?: string, want_photo?: bool}  $about */
    public function give(array $about, string $title, string $who, string $due, string $key, Centre $centre, StaffMember $me): QualityTask
    {
        return DB::transaction(function () use ($about, $title, $who, $due, $key, $centre, $me): QualityTask {
            $first = QualityTask::query()->where('key', $key)->first();

            if ($first !== null) {
                return $first;
            }

            $person = StaffMember::query()->where('status', 'active')->find($who) ?? throw new Refusal('This colleague does not work here any more. Choose somebody else.');
            $incident = isset($about['incident_id']) ? Incident::query()->lockForUpdate()->findOrFail($about['incident_id']) : null;
            $incident?->stage === 'closed' && throw new Refusal('This one is closed. Open it again first.');
            $task = QualityTask::create([...$about, 'title' => $title, 'for_id' => $person->id, 'due_on' => $due, 'made_by' => $me->id, 'key' => $key]);
            $incident === null || IncidentLine::create(['incident_id' => $incident->id, 'staff_member_id' => $me->id, 'text' => "{$person->name} does this until ".Carbon::parse($due)->format('j M').": {$title}"]);
            $person->id === $me->id || $this->messenger->toStaff('task_given', ['centre' => $this->looks->of($centre)->messageName(), 'day' => Carbon::parse($due)->format('j F'), 'link' => route('centre.quality')], $person->phone);

            return $task;
        });
    }

    /** Whoever has it, or the lead when somebody is away. */
    public function done(string $id, string $note, bool $lead, Centre $centre, StaffMember $me, ?string $file = null): void
    {
        $jpg = $file === null ? null : $this->marks->draw($file);
        DB::transaction(function () use ($id, $note, $lead, $centre, $me, $jpg): void {
            $task = QualityTask::query()->lockForUpdate()->when(! $lead, fn ($q) => $q->where('for_id', $me->id))->findOrFail($id);
            $task->done_at === null || throw new Refusal('This is done already.');
            // Repairs of a walk, of a risk, of a practised failure and of a pilot are looked at by somebody else.
            $looks = $task->practice_id !== null || $task->pilot_id !== null || $this->marks->on($centre) && ($task->round_id !== null || $task->risk_id !== null || $task->want_photo);
            $looks && $task->want_photo && $jpg === null && throw ValidationException::withMessages(['picture' => 'Add a photo of how it is now.']);
            $task->update(['look' => $looks ? 'wait' : '', 'done_at' => now(), 'done_by' => $me->id, 'note' => $note, 'ask_on' => Country::of($centre->country)->today()->addDays($this->rules->number('helpedAfterDays'))->toDateString()]);
            $looks && $this->line($task, "Done: {$note}", $me);
            $jpg === null || $this->marks->keep(['task_id' => $task->id], '', $jpg, $me);
            $task->incident_id === null || IncidentLine::create(['incident_id' => $task->incident_id, 'staff_member_id' => $me->id, 'text' => "Done: {$task->title} ({$note})"]);
        });
    }

    /** Is it really repaired? Somebody else says so. Not yet: the same person goes on, and the day stays. */
    public function judge(string $id, bool $fine, string $words, StaffMember $me): void
    {
        DB::transaction(function () use ($id, $fine, $words, $me): void {
            $task = QualityTask::query()->lockForUpdate()->findOrFail($id);
            $task->look === 'wait' || throw new Refusal('Somebody has looked at it already.');
            $alone = $task->done_by === $me->id;
            $alone && ! PolicyReport::alone($me) && throw new Refusal('You did it yourself. Somebody else has to look.');
            $task->update($fine ? ['look' => 'fine', 'looked_by' => $me->id, 'looked_at' => now(), 'alone' => $alone] : ['look' => 'back', 'done_at' => null, 'done_by' => null, 'note' => null, 'ask_on' => null]);
            $this->line($task, ($fine ? 'Looked at it, it is fine' : 'Not yet').($words === '' ? '' : ": {$words}"), $me);
        });
    }

    /** A change that did not help is not finished. The lead gives a new task, the old one stays as it was. */
    public function helped(string $id, bool $yes, StaffMember $me): QualityTask
    {
        return DB::transaction(function () use ($id, $yes, $me): QualityTask {
            $task = QualityTask::query()->lockForUpdate()->whereNotNull('done_at')->findOrFail($id);
            $task->helped === null || throw new Refusal('Somebody has answered this already.');
            $task->update(['helped' => $yes]);
            $task->incident_id === null || IncidentLine::create(['incident_id' => $task->incident_id, 'staff_member_id' => $me->id, 'text' => ($yes ? 'It helped: ' : 'It did not help: ').$task->title]);

            return $task;
        });
    }

    private function line(QualityTask $task, string $words, StaffMember $me): void
    {
        TaskLine::create(['task_id' => $task->id, 'words' => $words, 'by_id' => $me->id]);
    }
}
