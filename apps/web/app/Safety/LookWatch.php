<?php

declare(strict_types=1);

namespace App\Safety;

use App\Access\Ability;
use App\Activity\Activity;
use App\Activity\ActivityLog;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Diary\Visit;
use App\Patients\Patient;
use App\Refusal;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** Reads the log of a day and keeps the looks that somebody should ask about. */
final readonly class LookWatch
{
    /** Only looking. Every other line in the log is work for the patient. */
    public const array READING = ['patient.opened', 'patient.care_read', 'note.read', 'passport.read', 'patient.form_read'];

    public function __construct(private LookRules $looks, private SafetyRules $rules, private IncidentDesk $incidents, private ActivityLog $log) {}

    /** Called each night, inside the centre. Safe to run again. */
    public function day(string $day, Country $country): int
    {
        $from = Carbon::parse($day, $country->timezone)->startOfDay();
        $reads = $this->reads($from, $from->copy()->addDay());

        if ($reads->isEmpty()) {
            return 0;
        }

        $team = StaffMember::query()->get()->keyBy('id');
        $people = Patient::query()->whereKey($reads->pluck('patient_id')->unique()->all())->get()->keyBy('id');
        $near = $this->rules->near();
        $with = $this->withReason(array_values($people->modelKeys()), $from->copy()->subDays($near['before']), $from->copy()->addDays($near['after'] + 1));
        $who = fn (StaffMember $m): array => ['name' => $m->name, 'phone' => $m->phone];
        $all = $team->map($who);
        $kept = 0;

        foreach ($reads as $read) {
            $staff = $team->get($read->staff_member_id);
            $patient = $people->get($read->patient_id);

            if ($staff === null || $patient === null) {
                continue;
            }

            $why = $this->looks->reasons($who($staff), ['name' => $patient->name(), 'last' => $patient->last_name, 'phone' => $patient->phone], array_values($all->except($staff->id)->all()), isset($with[$patient->id]));
            $kept += $why === [] ? 0 : $this->keep($staff->id, $patient->id, $day, (int) $read->looks, $why);
        }

        foreach ($reads->groupBy('staff_member_id') as $staffId => $mine) {
            $files = $mine->count();
            $files >= $this->rules->look('manyAtLeast') && $this->looks->many($files, $this->usual((string) $staffId, $from)) && $kept += $this->keep((string) $staffId, null, $day, $files, ['many']);
        }

        return $kept;
    }

    public function check(LookFlag $flag, bool $fine, string $note, StaffMember $by): ?Incident
    {
        $flag = LookFlag::query()->lockForUpdate()->findOrFail($flag->id);

        if ($flag->state !== 'open') {
            throw new Refusal('Somebody else has answered already.');
        }

        if (! $this->mayCheck($flag, $by)) {
            throw new Refusal('Somebody else has to look at your own one.');
        }

        $flag->update(['state' => $fine ? 'fine' : 'incident', 'note' => $note, 'checked_by' => $by->id, 'checked_at' => now()]);
        $staff = StaffMember::query()->findOrFail($flag->staff_member_id)->name;
        $this->log->centre($by, $fine ? 'look.fine' : 'look.incident', ['person' => $staff]);

        return $fine ? null : $this->incidents->report(['kind' => 'privacy', 'harm' => 'none', 'words' => "{$staff} opened ".($flag->patient_id === null ? "{$flag->looks} files" : 'a file')." on {$flag->day}, and we found no reason. {$note}", 'place' => '', 'day' => $flag->day], $flag->patient_id, $by, true);
    }

    /** The own look is for somebody else, when there is somebody else. */
    public function mayCheck(LookFlag $flag, StaffMember $by): bool
    {
        return $flag->staff_member_id !== $by->id || StaffMember::query()->where('status', 'active')->whereKeyNot($by->id)->get()->every(fn (StaffMember $m): bool => ! $m->may(Ability::HandleSafety));
    }

    /** @param  list<string>  $why */
    private function keep(string $staffId, ?string $patientId, string $day, int $looks, array $why): int
    {
        $flag = LookFlag::query()->where(['staff_member_id' => $staffId, 'day' => $day])->where('patient_id', $patientId)->first();

        if ($flag !== null) {
            $flag->state === 'open' && $flag->update(['looks' => $looks, 'reasons' => $why]);

            return 0;
        }

        LookFlag::create(['staff_member_id' => $staffId, 'patient_id' => $patientId, 'day' => $day, 'looks' => $looks, 'reasons' => $why]);

        return 1;
    }

    /** @return Collection<int, object{staff_member_id: string, patient_id: string, looks: int}&\stdClass> */
    private function reads(Carbon $from, Carbon $to): Collection
    {
        /** @var Collection<int, object{staff_member_id: string, patient_id: string, looks: int}&\stdClass> $found */
        $found = Activity::query()->whereIn('action', self::READING)->whereNotNull(['patient_id', 'staff_member_id'])->where('created_at', '>=', $from)->where('created_at', '<', $to)
            ->toBase()->selectRaw('staff_member_id, patient_id, count(*) as looks')->groupBy('staff_member_id', 'patient_id')->get();

        return $found;
    }

    /**
     * @param  list<string>  $ids
     * @return array<string, int>
     */
    private function withReason(array $ids, Carbon $from, Carbon $to): array
    {
        $visits = Visit::query()->whereIn('patient_id', $ids)->where('state', '<>', 'cancelled')->where('starts_at', '>=', $from)->where('starts_at', '<', $to)->distinct()->toBase()->pluck('patient_id');
        $work = Activity::query()->whereIn('patient_id', $ids)->whereNotIn('action', self::READING)->where('created_at', '>=', $from)->where('created_at', '<', $to)->distinct()->toBase()->pluck('patient_id');

        return array_flip([...$visits->all(), ...$work->all()]);
    }

    /** @return list<int> */
    private function usual(string $staffId, Carbon $before): array
    {
        return array_values(Activity::query()->whereIn('action', self::READING)->where('staff_member_id', $staffId)->where('created_at', '>=', $before->copy()->subDays(30))->where('created_at', '<', $before)
            ->toBase()->selectRaw('count(distinct patient_id) as files')->groupByRaw('(created_at at time zone ?)::date', [$before->timezoneName])->pluck('files')->map(fn (mixed $n): int => (int) $n)->all());
    }
}
