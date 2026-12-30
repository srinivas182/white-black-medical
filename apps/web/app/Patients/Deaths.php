<?php

declare(strict_types=1);

namespace App\Patients;

use App\Activity\ActivityLog;
use App\Centres\StaffMember;
use App\Diary\Visit;
use App\Diary\Waiting;
use App\Messages\CentreMessage;
use App\Programmes\CarePlan;
use App\Programmes\PlanLine;
use App\Programmes\PlanStep;
use App\Refusal;
use App\Wards\Stay;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** One place that knows who has died. From then on nothing goes to that phone, and no list asks anybody to call. */
final readonly class Deaths
{
    public const string STOPS = 'This person has died. Nothing is sent to this phone. Talk with the family.';

    public function __construct(private ActivityLog $log) {}

    public static function has(string $patientId): bool
    {
        return self::among([$patientId])->isNotEmpty();
    }

    /**
     * Also when a stay ended with it, or when it stands in an old file that was put together with this one.
     *
     * @param  list<string>  $patients
     * @return Collection<string, bool>
     */
    public static function among(array $patients): Collection
    {
        $olds = Patient::query()->withoutGlobalScope('real')->whereIn('merged_into', $patients)->pluck('merged_into', 'id');
        $files = [...$patients, ...$olds->keys()->all()];
        $dead = PatientDeath::query()->whereIn('patient_id', $files)->whereNull('off_at')->pluck('patient_id')->merge(Stay::query()->whereIn('patient_id', $files)->where('way', 'died')->pluck('patient_id'));

        return $dead->mapWithKeys(fn (mixed $id): array => [(string) ($olds->get((string) $id) ?? $id) => true])->toBase();
    }

    /** @return array{visits: int, plans: int, stays: int} What was stopped, and planned stays that a person has to look at */
    public function tell(Patient $patient, ?string $day, string $told, StaffMember $me): array
    {
        return DB::transaction(function () use ($patient, $day, $told, $me): array {
            Patient::query()->whereKey($patient->id)->lockForUpdate()->first();

            if (! PatientDeath::query()->where('patient_id', $patient->id)->whereNull('off_at')->exists()) {
                PatientDeath::create(['patient_id' => $patient->id, 'body' => ['day' => $day, 'told' => $told], 'staff_id' => $me->id]);
                $this->log->centre($me, 'patient.died', ['person' => $patient->name()], patientId: $patient->id);
            }

            return $this->quiet($patient->id, $me);
        });
    }

    /**
     * Visits and reminders stop without a word to anybody.
     *
     * @return array{visits: int, plans: int, stays: int}
     */
    public function quiet(string $patientId, StaffMember $me): array
    {
        $files = Patient::query()->withoutGlobalScope('real')->where('merged_into', $patientId)->pluck('id')->push($patientId)->all();
        CentreMessage::query()->whereIn('patient_id', $files)->where('state', 'waiting')->update(['state' => 'failed', 'reason' => 'This person has died. It was not sent.']);
        $visits = Visit::query()->whereIn('patient_id', $files)->where('state', 'booked')->where('starts_at', '>', now())->update(['state' => 'cancelled', 'cancelled_because' => 'This person has died', 'reminded_at' => now()]);
        Waiting::query()->whereIn('patient_id', $files)->delete();
        $plans = CarePlan::query()->whereIn('patient_id', $files)->where('state', 'on')->lockForUpdate()->get();

        foreach ($plans as $p) {
            $p->update(['state' => 'ended', 'ended' => ['why' => 'died', 'words' => ''], 'ended_at' => now()]);
            PlanStep::query()->where(['plan_id' => $p->id, 'state' => 'open'])->update(['state' => 'gone']);
            PlanLine::create(['plan_id' => $p->id, 'step_id' => null, 'kind' => 'ended', 'words' => 'This person has died', 'actor' => $me->name]);
        }

        return ['visits' => $visits, 'plans' => $plans->count(), 'stays' => Stay::query()->whereIn('patient_id', $files)->whereIn('state', ['asked', 'in'])->count()];
    }

    public function mistake(Patient $patient, string $why, StaffMember $me): void
    {
        DB::transaction(function () use ($patient, $why, $me): void {
            $row = PatientDeath::query()->where('patient_id', $patient->id)->whereNull('off_at')->lockForUpdate()->first() ?? throw new Refusal('It stands in a stay in hospital, or it is taken back already.');
            $row->update(['off_by' => $me->id, 'off_at' => now(), 'off_why' => $why]);
            $this->log->centre($me, 'patient.lives', ['person' => $patient->name(), 'why' => $why], patientId: $patient->id);
        });
    }

    /** @return ?array{day: ?string, by: string, at: string, mayUndo: bool} */
    public function card(Patient $patient, string $zone): ?array
    {
        $row = PatientDeath::query()->where('patient_id', $patient->id)->whereNull('off_at')->first();

        if ($row !== null) {
            return ['day' => $row->body['day'], 'by' => (string) StaffMember::query()->find($row->staff_id)?->name, 'at' => $row->created_at->copy()->setTimezone($zone)->format('Y-m-d H:i'), 'mayUndo' => true];
        }

        $stay = Stay::query()->where(['patient_id' => $patient->id, 'way' => 'died'])->latest('ended_at')->first();

        return $stay?->ended_at === null ? null : ['day' => $stay->ended_at->copy()->setTimezone($zone)->toDateString(), 'by' => (string) StaffMember::query()->find($stay->ended_by)?->name, 'at' => $stay->ended_at->copy()->setTimezone($zone)->format('Y-m-d H:i'), 'mayUndo' => false];
    }
}
