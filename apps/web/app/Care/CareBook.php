<?php

declare(strict_types=1);

namespace App\Care;

use App\Activity\ActivityLog;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Diary\Visit;
use App\Diary\VisitState;
use App\Patients\Patient;
use App\Prices\Service;
use App\Refusal;
use App\Shelf\ShelfBook;
use App\Shelf\ShelfStock;
use Illuminate\Support\Carbon;

/** Writes down what was measured and done. Nothing is ever changed or deleted here. */
final readonly class CareBook
{
    public function __construct(private WarningLevels $levels, private ActivityLog $log, private ShelfBook $shelf) {}

    /** @param  array<string, int|float|string>  $values */
    public function measure(Patient $patient, array $values, string $note, Carbon $takenAt, string $key, Country $country, StaffMember $by): VitalSigns
    {
        // Tapped twice on a slow line: the first one counts.
        $before = VitalSigns::query()->where('key', $key)->first();

        if ($before !== null) {
            return $before;
        }

        $set = VitalSigns::create([
            'patient_id' => $patient->id, 'visit_id' => $this->visitNow($patient, $country)?->id, 'values' => $values, 'note' => $note ?: null,
            'signals' => $this->look($patient, $values), 'taken_at' => $takenAt, 'taken_by' => $by->id, 'key' => $key,
        ]);
        // Which values stays out of the log: the desk can read it.
        $this->log->centre($by, 'care.measured', ['person' => $patient->name()], patientId: $patient->id);

        return $set;
    }

    /** @param  array<string, int|float|string>  $values  Empty: it was never true, for example another patient */
    public function correct(string $id, Patient $patient, array $values, string $note, string $why, string $key, StaffMember $by): void
    {
        if (VitalSigns::query()->where('key', $key)->exists()) {
            return;
        }

        $old = VitalSigns::query()->whereIn('patient_id', self::files($patient))->findOrFail($id);

        if ($old->values === [] || VitalSigns::query()->where('corrects_id', $old->id)->exists()) {
            throw new Refusal('Somebody corrected this already. Look at the newest line.');
        }

        VitalSigns::create([
            'patient_id' => $patient->id, 'visit_id' => $old->visit_id, 'values' => $values, 'note' => $note ?: null, 'signals' => $values === [] ? null : $this->look($patient, $values),
            'corrects_id' => $old->id, 'why' => $why, 'taken_at' => $old->taken_at, 'taken_by' => $by->id, 'key' => $key,
        ]);
        $this->log->centre($by, $values === [] ? 'care.taken_out' : 'care.corrected', ['person' => $patient->name()], patientId: $patient->id);
    }

    /**
     * @param  list<array{name: string, count: int, batch: string}>  $items
     * @param  list<array{stock: string, count: int}>  $used  From the shelf of the centre
     * @return string What the person must know about the bill
     */
    public function treat(Patient $patient, ?string $serviceId, string $what, array $items, string $key, Country $country, StaffMember $by, array $used = []): string
    {
        $visit = $this->visitNow($patient, $country);
        $words = match (true) {
            $serviceId === null => 'With your name and the time.',
            $visit === null => 'There is no visit today. Tell the desk if it must be paid.',
            $visit->bill_id !== null => 'The bill of this visit is made already. Tell the desk.',
            default => 'The desk finds it on the bill of this visit.',
        };

        if (Treatment::query()->where('key', $key)->exists()) {
            return $words;
        }

        $service = $serviceId === null ? null : Service::query()->where('offered', true)->findOrFail($serviceId);

        foreach ($used as $take) {
            $stock = ShelfStock::query()->with('item')->findOrFail($take['stock']);
            $items[] = ['name' => $stock->item->title(), 'count' => $take['count'], 'batch' => $stock->batch];
        }

        $treatment = Treatment::create([
            'patient_id' => $patient->id, 'visit_id' => $visit?->id, 'service_id' => $service?->id,
            'what' => implode(': ', array_filter([$service?->name, $what])), 'items' => $items, 'done_by' => $by->id, 'key' => $key,
        ]);
        $used === [] || $this->shelf->used($treatment, $used, $country, $by);
        $this->log->centre($by, 'care.treated', ['person' => $patient->name()], patientId: $patient->id);

        return $words;
    }

    public function undo(string $id, Patient $patient, string $why, StaffMember $by): void
    {
        $old = Treatment::query()->whereIn('patient_id', self::files($patient))->whereNull('undoes_id')->findOrFail($id);

        if (Treatment::query()->where('undoes_id', $old->id)->exists()) {
            throw new Refusal('This was taken back already.');
        }

        $undo = Treatment::create(['patient_id' => $patient->id, 'visit_id' => $old->visit_id, 'what' => $why, 'items' => [], 'undoes_id' => $old->id, 'done_by' => $by->id, 'key' => (string) str()->uuid()]);
        $this->shelf->undone($old, $undo, $by);
        $this->log->centre($by, 'care.undone', ['person' => $patient->name()], patientId: $patient->id);
    }

    /** The visit of today that this belongs to: who is inside first, then who waits. */
    public function visitNow(Patient $patient, Country $country): ?Visit
    {
        $today = $country->today();

        return Visit::query()->where('patient_id', $patient->id)->where('starts_at', '>=', $today)->where('starts_at', '<', $today->copy()->addDay())
            ->whereIn('state', [VisitState::Inside, VisitState::Arrived, VisitState::Done])->get()
            ->sortBy(fn (Visit $v): int => match ($v->state) {
                VisitState::Inside => 0, VisitState::Arrived => 1, default => 2,
            })->first();
    }

    /**
     * This file and the ones that were put into it. A line cannot be moved, so it is found this way.
     *
     * @return list<string>
     */
    public static function files(Patient $patient): array
    {
        return self::filesOf($patient->id);
    }

    /** @return list<string> */
    public static function filesOf(string $patientId): array
    {
        return [$patientId, ...array_values(array_map(strval(...), Patient::query()->withoutGlobalScope('real')->where('merged_into', $patientId)->pluck('id')->all()))];
    }

    /**
     * How often each service was done in a visit, for the bill.
     *
     * @return array<string, int>
     */
    public static function servicesOf(string $visitId): array
    {
        $undone = Treatment::query()->where('visit_id', $visitId)->whereNotNull('undoes_id')->pluck('undoes_id');

        /** @var array<string, int> */
        return Treatment::query()->where('visit_id', $visitId)->whereNotNull('service_id')->whereNotIn('id', $undone)->pluck('service_id')->countBy()->all();
    }

    /**
     * @param  array<string, int|float|string>  $values
     * @return ?array{version: string, points: array<string, int>}
     */
    private function look(Patient $patient, array $values): ?array
    {
        return $this->levels->look(Carbon::parse($patient->birth_date)->age, $patient->sex, $values);
    }
}
