<?php

declare(strict_types=1);

namespace App\Safety;

use App\Access\Ability;
use App\Activity\ActivityLog;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Look\Looks;
use App\Messages\Messenger;
use App\Quality\QualityTask;
use App\Refusal;
use App\Tenancy\CentreContext;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Incidents and near misses, from the report to what we learned. */
final readonly class IncidentDesk
{
    public function __construct(private SafetyRules $rules, private ActivityLog $log, private Messenger $messenger, private CentreContext $context, private Looks $looks) {}

    /** @param  array{kind: string, harm: string, words: string, place: string, day: string}  $data */
    public function report(array $data, ?string $patientId, StaffMember $by, bool $withName): Incident
    {
        $centre = Centre::query()->findOrFail($this->context->requireCentreId());
        DB::select('select pg_advisory_xact_lock(hashtextextended(?, 0))', ["incident:{$centre->id}"]);
        $level = $this->rules->level($data['harm']);
        $incident = Incident::create([...$data, 'number' => (int) Incident::query()->max('number') + 1, 'level' => $level, 'patient_id' => $patientId, 'reported_by' => $withName ? $by->id : null]);
        $this->addSteps($incident, $level);
        // Without a name means: not in the log either.
        $this->log->centre($withName ? $by : null, 'incident.reported', ['number' => (string) $incident->number], 'Somebody');
        $level === 1 && $this->alarm($centre);

        return $incident;
    }

    public function done(IncidentStep $step, string $note, StaffMember $by): void
    {
        $incident = $this->running($step->incident_id);
        $step = IncidentStep::query()->lockForUpdate()->findOrFail($step->id);

        if ($step->done_at !== null) {
            throw new Refusal('This step is done already.');
        }

        $step->update(['done_by' => $by->id, 'done_at' => now(), 'note' => $note ?: null]);
        $incident->stage === 'open' && $incident->update(['stage' => 'working']);
        $this->line($incident, $by, 'Done: '.$this->title($step, $incident).($note === '' ? '' : " ({$note})"));
    }

    public function addStep(Incident $incident, string $title, Carbon $due, StaffMember $by): void
    {
        $incident = $this->running($incident->id);
        IncidentStep::create(['incident_id' => $incident->id, 'title' => $title, 'due_at' => $due]);
        $this->line($incident, $by, "New step: {$title}");
    }

    public function write(Incident $incident, string $words, StaffMember $by): void
    {
        $this->line($this->running($incident->id), $by, $words);
    }

    /** The reporter guesses, the lead decides. A worse level brings more steps, a better one takes none away. */
    public function setLevel(Incident $incident, int $level, string $why, StaffMember $by): void
    {
        $incident = $this->running($incident->id);

        if ($incident->level === $level) {
            return;
        }

        $this->line($incident, $by, "Level {$incident->level} is now level {$level}: {$why}");
        $incident->update(['level' => $level]);
        $this->addSteps($incident, $level);
    }

    public function close(Incident $incident, string $learned, StaffMember $by): void
    {
        $incident = $this->running($incident->id);

        if ($incident->steps()->whereNull('done_at')->exists()) {
            throw new Refusal('Some steps are not done yet. Finish them first.');
        }

        if (QualityTask::query()->where('incident_id', $incident->id)->whereNull('done_at')->exists()) {
            throw new Refusal('A colleague still has something to do for this. Wait for it, or mark it as done.');
        }

        $incident->update(['stage' => 'closed', 'learned' => $learned, 'closed_at' => now()]);
        $this->line($incident, $by, 'Closed');
        $this->log->centre($by, 'incident.closed', ['number' => (string) $incident->number]);
    }

    public function openAgain(Incident $incident, string $why, StaffMember $by): void
    {
        $incident = Incident::query()->lockForUpdate()->findOrFail($incident->id);

        if ($incident->stage !== 'closed') {
            throw new Refusal('It is open already.');
        }

        $incident->update(['stage' => 'working', 'closed_at' => null]);
        $this->line($incident, $by, "Opened again: {$why}");
        $this->log->centre($by, 'incident.again', ['number' => (string) $incident->number]);
    }

    public function title(IncidentStep $step, Incident $incident): string
    {
        return $step->title ?? $this->rules->step((string) $step->key, $incident->kind)['title'] ?? '';
    }

    private function addSteps(Incident $incident, int $level): void
    {
        $has = $incident->steps()->pluck('key')->all();

        foreach ($this->rules->steps($incident->kind, $level) as $step) {
            in_array($step['key'], $has, true) || IncidentStep::create(['incident_id' => $incident->id, 'key' => $step['key'], 'due_at' => now()->addHours($step['hours'])]);
        }
    }

    private function alarm(Centre $centre): void
    {
        foreach (StaffMember::query()->where('status', 'active')->get()->filter(fn (StaffMember $m): bool => $m->may(Ability::HandleSafety)) as $lead) {
            $this->messenger->toStaff('incident_serious', ['centre' => $this->looks->of($centre)->name(), 'link' => route('centre.safety')], $lead->phone);
        }
    }

    private function running(string $id): Incident
    {
        $incident = Incident::query()->lockForUpdate()->findOrFail($id);

        return $incident->stage === 'closed' ? throw new Refusal('This one is closed. Open it again first.') : $incident;
    }

    private function line(Incident $incident, StaffMember $by, string $text): void
    {
        IncidentLine::create(['incident_id' => $incident->id, 'staff_member_id' => $by->id, 'text' => $text]);
    }
}
