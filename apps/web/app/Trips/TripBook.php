<?php

declare(strict_types=1);

namespace App\Trips;

use App\Activity\ActivityLog;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Patients\Patient;
use App\Refusal;
use App\Tenancy\CentreContext;
use App\Updates\Updates;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Writes emergency trips down. A phone sends its taps when it can, perhaps hours later and more than once: each one counts once,
 * with the time of the tap. After the handover a trip is closed. A tap from before that still comes in, and is marked.
 *
 * @phpstan-type Said array{key: string, kind: string, body: array<string, mixed>, at: Carbon}
 */
final readonly class TripBook
{
    public const string UPDATE = 'trips';

    public function __construct(private TripRules $rules, private ActivityLog $log, private Updates $updates, private CentreContext $context) {}

    public function on(Centre $centre): bool
    {
        return $this->updates->has(self::UPDATE, $centre);
    }

    /**
     * @param  list<Said>  $lines  In the order of the taps
     * @return array{trip: Trip, refused: list<array{key: string, why: string}>}
     */
    public function write(string $key, Carbon $startedAt, array $lines, StaffMember $me): array
    {
        return DB::transaction(function () use ($key, $startedAt, $lines, $me): array {
            DB::select('select pg_advisory_xact_lock(hashtextextended(?, 0))', ['trips:'.$this->context->requireCentreId()]);
            $trip = Trip::query()->where('key', $key)->lockForUpdate()->first() ?? $this->begin($key, $startedAt, $me);
            $trip->made_by === $me->id || throw new Refusal('This trip belongs to a colleague.');
            $known = TripLine::query()->whereIn('key', array_column($lines, 'key'))->pluck('key')->flip();
            $many = TripLine::query()->where('trip_id', $trip->id)->count();
            $refused = [];

            foreach ($lines as $line) {
                if ($known->has($line['key'])) {
                    continue;
                }

                $why = $many >= $this->rules->number('mostLines') ? 'This trip is full. Write the rest on paper.' : $this->no($trip, $line);

                if ($why !== null) {
                    $refused[] = ['key' => $line['key'], 'why' => $why];

                    continue;
                }

                $known->put($line['key'], true);
                $many++;
                $this->add($trip, $line, $me);
            }

            return ['trip' => $trip, 'refused' => $refused];
        });
    }

    /**
     * Somebody has read it and takes over. It works once.
     *
     * @param  array{name: string, job: string, place: string, way: string}  $who
     * @param  int  $read  Number of the newest line on the page of this person
     */
    public function take(string $id, array $who, int $read, ?StaffMember $by): void
    {
        DB::transaction(function () use ($id, $who, $read, $by): void {
            $trip = Trip::query()->lockForUpdate()->findOrFail($id);
            $trip->state === 'on' || throw new Refusal('Somebody has taken over already, or the trip has ended.');
            $by?->id === $trip->made_by && throw new Refusal('Somebody else has to take over, not the crew.');
            $this->newest($trip) > $read && throw new Refusal('The crew has written something new. Read it first, and then take over.');
            $this->close($trip, now(), $who, $by, $by->name ?? $who['name'].', from outside');
        });
    }

    /** Which file it belongs to. The number of the file and the birth date both have to fit. */
    public function file(Trip $trip, int $number, string $birthDate, StaffMember $me): Patient
    {
        $patient = Patient::query()->where('file_number', $number)->first();
        ($patient === null || $patient->birth_date !== $birthDate) && throw new Refusal('This number and this birth date do not belong together. Look at the file once more.');
        $trip->patient_id !== null && $trip->patient_id !== $patient->id && throw new Refusal('This trip lies in another file already.');
        $trip->update(['patient_id' => $patient->id]);
        $this->log->centre($me, 'trip.filed', ['number' => (string) $trip->number, 'person' => $patient->name()], patientId: $patient->id);

        return $patient;
    }

    public function newest(Trip $trip): int
    {
        return (int) TripLine::query()->where('trip_id', $trip->id)->max('id');
    }

    private function begin(string $key, Carbon $startedAt, StaffMember $me): Trip
    {
        $startedAt->lt(now()->subDays($this->rules->number('lateDays'))) && throw new Refusal("This is older than {$this->rules->number('lateDays')} days. Write it on paper, and tell your centre.");

        return Trip::create(['key' => $key, 'number' => (int) Trip::query()->max('number') + 1, 'who' => Trip::NOBODY, 'made_by' => $me->id, 'started_at' => $this->past($startedAt)]);
    }

    /** @param  Said  $line */
    private function no(Trip $trip, array $line): ?string
    {
        return match (true) {
            $trip->state !== 'on' && $trip->handed_at !== null && $line['at']->gt($trip->handed_at) => 'The trip was closed before this tap. Tell the person who took over.',
            $trip->state !== 'on' && in_array($line['kind'], ['handed', 'end', 'to'], true) => 'The trip is closed already.',
            $line['kind'] === 'undo' && ! TripLine::query()->where(['trip_id' => $trip->id, 'key' => (string) $line['body']['key']])->whereIn('kind', ['tap', 'values', 'words', 'card'])->exists() => 'There is nothing to take back.',
            default => null,
        };
    }

    /** @param  Said  $line */
    private function add(Trip $trip, array $line, StaffMember $me): void
    {
        ['kind' => $kind, 'body' => $body, 'at' => $at] = [...$line, 'at' => $this->past($line['at'])];
        TripLine::create(['trip_id' => $trip->id, 'key' => $line['key'], 'kind' => $kind, 'mark' => $kind === 'tap' ? $this->rules->mark((string) $body['tap']) : null, 'body' => $body, 'late' => $trip->state !== 'on', 'made_by' => $me->id, 'at' => $at]);

        if ($kind === 'who') {
            $trip->update(['who' => ['name' => (string) $body['name'], 'age' => (string) $body['age'], 'sex' => (string) $body['sex']]]);
        } elseif ($kind === 'to') {
            $trip->update(['to_us' => $body['here'] === true, 'due_at' => is_int($body['minutes']) ? $at->copy()->addMinutes($body['minutes']) : null]);
        } elseif ($kind === 'end') {
            $trip->update(['state' => 'off', 'ended' => (string) $body['why'], 'handed_at' => $at, 'closed_at' => now()]);
            $this->log->centre($me, 'trip.off', ['number' => (string) $trip->number, 'why' => $this->rules->ends[(string) $body['why']]]);
        } elseif ($kind === 'handed') {
            $this->close($trip, $at, ['name' => (string) $body['name'], 'job' => (string) $body['job'], 'place' => (string) $body['place'], 'way' => 'phone'], null, $me->name);
        }
    }

    /** @param  array{name: string, job: string, place: string, way: string}  $who */
    private function close(Trip $trip, Carbon $at, array $who, ?StaffMember $by, string $actor): void
    {
        $trip->update(['state' => 'handed', 'handed_at' => $at, 'closed_at' => now(), 'taken' => $who, 'taken_by' => $by?->id]);
        $this->log->centre($by, 'trip.handed', ['number' => (string) $trip->number, 'to' => $who['name']], actor: $actor, patientId: $trip->patient_id);
    }

    /** The clock of a phone can be wrong. */
    private function past(Carbon $at): Carbon
    {
        return $at->isFuture() ? now() : $at;
    }
}
