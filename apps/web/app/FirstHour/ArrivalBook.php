<?php

declare(strict_types=1);

namespace App\FirstHour;

use App\Activity\ActivityLog;
use App\Ambulances\AmbulanceAsk;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Patients\Patient;
use App\Refusal;
use App\Tenancy\CentreContext;
use App\Trips\Trip;
use App\Trips\TripBook;
use App\Trips\TripLine;
use App\Updates\Updates;
use App\Wards\WardSetDesk;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Writes the first hour of a patient down. Care never waits for a name, for a file or for this page.
 * Every step has a person and a time, and nobody can change it afterwards.
 *
 * @phpstan-type Who array{name: string, age: string, sex: string}
 */
final readonly class ArrivalBook
{
    public const string UPDATE = 'first-hour';

    public function __construct(private HourRules $rules, private TripBook $trips, private ActivityLog $log, private Updates $updates, private CentreContext $context) {}

    public function on(Centre $centre): bool
    {
        return $this->updates->has(self::UPDATE, $centre);
    }

    /** @param  Who  $who */
    public function come(string $key, array $who, string $what, string $way, int $ago, StaffMember $me): Arrival
    {
        return $this->alone(fn (): Arrival => $this->known($key) ?? $this->begin($key, $who, $what, $way, now()->subMinutes($ago), $me));
    }

    /** The crew stands here with the patient. What it has written comes along. */
    public function fromTrip(string $id, string $key, StaffMember $me): Arrival
    {
        return $this->alone(function () use ($id, $key, $me): Arrival {
            $trip = self::coming()->findOrFail($id);

            if (($there = Arrival::query()->where('trip_id', $trip->id)->first()) !== null) {
                return $there;
            }

            $door = TripLine::query()->where(['trip_id' => $trip->id, 'mark' => 'door'])->max('at');
            $a = $this->begin($key, $trip->who, "Emergency trip {$trip->number}", 'ambulance', $door === null ? now() : Carbon::parse($door), $me, ['trip_id' => $trip->id, 'patient_id' => $trip->patient_id]);
            $this->line($a, 'trip', ['number' => (string) $trip->number], $me);

            return $a;
        });
    }

    /** An ambulance that this centre has asked for, on its way to an own door. */
    public function fromAsk(string $id, string $key, StaffMember $me): Arrival
    {
        return $this->alone(function () use ($id, $key, $me): Arrival {
            $ask = AmbulanceAsk::query()->whereIn('state', ['left', 'arrived', 'handed'])->where('created_at', '>', now()->subDay())->findOrFail($id);
            ($ask->to_place['typed'] ?? true) && abort(404);

            if (($there = Arrival::query()->where('ambulance_ask_id', $ask->id)->first()) !== null) {
                return $there;
            }

            $a = $this->begin($key, ['name' => $ask->who['name'], 'age' => '', 'sex' => 'unknown'], $ask->words, 'ambulance', now(), $me, ['ambulance_ask_id' => $ask->id, 'patient_id' => $ask->patient_id]);
            $this->line($a, 'ambulance', ['number' => (string) $ask->number], $me);

            return $a;
        });
    }

    /** Puts a trip to somebody who was written down before the crew was found. */
    public function join(string $id, string $tripId, StaffMember $me): void
    {
        $this->alone(function () use ($id, $tripId, $me): void {
            $a = $this->open($id);
            $a->trip_id === null || throw new Refusal('A trip belongs to this patient already.');
            $trip = self::coming()->findOrFail($tripId);
            Arrival::query()->where('trip_id', $trip->id)->exists() && throw new Refusal('This trip belongs to another patient already.');
            $trip->patient_id !== null && $a->patient_id !== null && $trip->patient_id !== $a->patient_id && throw new Refusal('The trip lies in another file. Look who this is.');
            $a->update(['trip_id' => $trip->id, 'patient_id' => $a->patient_id ?? $trip->patient_id, ...($a->who['name'] === '' && $trip->who['name'] !== '' ? ['who' => $trip->who] : [])]);
            $this->line($a, 'trip', ['number' => (string) $trip->number], $me);
        });
    }

    /** From the crew. Whoever takes over has read the newest line, and it works once. */
    public function takeCrew(string $id, int $read, string $job, string $place, StaffMember $me): void
    {
        $this->alone(function () use ($id, $read, $job, $place, $me): void {
            $a = $this->open($id);
            $a->trip_id === null && throw new Refusal('No trip belongs to this patient.');
            $this->trips->take($a->trip_id, ['name' => $me->name, 'job' => $job, 'place' => $place, 'way' => 'here'], $read, $me);
            $a->update(['with_id' => $me->id]);
            $this->line($a, 'took', ['from' => 'crew'], $me);
        });
    }

    /** @param  Who  $who */
    public function who(string $id, array $who, StaffMember $me): void
    {
        $this->alone(function () use ($id, $who, $me): void {
            $a = $this->open($id);

            if ($a->who !== $who) {
                $a->update(['who' => $who]);
                $this->line($a, 'who', $who, $me);
            }
        });
    }

    /** The number of the file and the birth date both have to fit. A wrong file is worse than none. */
    public function file(string $id, int $number, string $born, StaffMember $me): Patient
    {
        return $this->alone(function () use ($id, $number, $born, $me): Patient {
            $a = $this->open($id);

            return $this->intoFile($a, $number, $born, $me);
        });
    }

    /** The name came when the person had left already. Only who it is changes, and only once. */
    public function fileLater(string $id, int $number, string $born, StaffMember $me): Patient
    {
        return $this->alone(function () use ($id, $number, $born, $me): Patient {
            $a = Arrival::query()->lockForUpdate()->findOrFail($id);
            $a->state === 'on' && throw new Refusal('This patient is still here. Put it into a file on the page of the first hour.');

            return $this->intoFile($a, $number, $born, $me);
        });
    }

    /** One tap opens every line of a signed set. */
    public function set(string $id, string $formId, string $key, StaffMember $me): void
    {
        $this->alone(function () use ($id, $formId, $key, $me): void {
            $a = $this->open($id);

            if ($this->said($key)) {
                return;
            }

            $form = HourForm::query()->where('kind', 'set')->whereNotNull('signed_at')->whereNull('off_at')->find($formId) ?? throw new Refusal('There is a new version of this set, or it was taken away. Open the page again.');
            ArrivalTask::query()->where(['arrival_id' => $a->id, 'form_id' => $form->id])->exists() && throw new Refusal('This set is open already. Look at its lines.');
            $many = $this->room($a, count($form->lines));

            foreach ($form->lines as $i => $l) {
                ArrivalTask::create(['arrival_id' => $a->id, 'form_id' => $form->id, 'kind' => $l['kind'], 'words' => $l['words'], 'place' => $many + $i + 1, 'due_at' => $l['minutes'] === null ? null : $a->came_at->copy()->addMinutes($l['minutes']), 'made_by' => $me->id]);
            }

            $this->line($a, 'set', ['name' => $form->name], $me, $key);
        });
    }

    public function task(string $id, string $words, string $key, StaffMember $me): void
    {
        $this->alone(function () use ($id, $words, $key, $me): void {
            $a = $this->open($id);

            if (! $this->said($key)) {
                WardSetDesk::noDose($words);
                ArrivalTask::create(['arrival_id' => $a->id, 'kind' => 'task', 'words' => $words, 'place' => $this->room($a, 1) + 1, 'made_by' => $me->id]);
                $this->line($a, 'task', ['words' => $words], $me, $key);
            }
        });
    }

    /** @param  bool  $done  False: it is not needed, and somebody says why */
    public function end(string $id, string $taskId, bool $done, ?string $words, StaffMember $me): void
    {
        $this->alone(function () use ($id, $taskId, $done, $words, $me): void {
            $a = $this->open($id);
            $task = $this->taskOf($a, $taskId);
            $done && $task->kind === 'measure' && throw new Refusal('Measure, and write the numbers. Then this is done by itself.');
            $done || $words !== null || throw ValidationException::withMessages(['words' => 'Write why it is not needed.']);
            $task->update([$done ? 'done_at' : 'off_at' => now(), $done ? 'done_by' : 'off_by' => $me->id, 'end_words' => $words]);
            $this->line($a, $done ? 'done' : 'not', ['task' => $task->words, 'words' => $words ?? ''], $me);
        });
    }

    /** @param  array<string, int|float|string>  $values */
    public function measured(string $id, array $values, ?string $taskId, string $key, StaffMember $me): void
    {
        $this->alone(function () use ($id, $values, $taskId, $key, $me): void {
            $a = $this->open($id);

            if ($this->said($key)) {
                return;
            }

            $task = $taskId === null ? null : $this->taskOf($a, $taskId);
            $task?->update(['done_at' => now(), 'done_by' => $me->id]);
            $this->line($a, 'values', ['values' => $values, 'task' => $task->words ?? ''], $me, $key);
        });
    }

    public function say(string $id, string $words, string $key, StaffMember $me): void
    {
        $this->alone(function () use ($id, $words, $key, $me): void {
            $a = $this->open($id);
            $this->said($key) || $this->line($a, 'words', ['words' => $words], $me, $key);
        });
    }

    /** What this person must not get. Everybody who looks after the patient reads it on top of the page. */
    public function mustNot(string $id, string $words, string $from, string $key, StaffMember $me): void
    {
        $this->alone(function () use ($id, $words, $from, $key, $me): void {
            $a = $this->open($id);
            $this->said($key) || $this->line($a, 'mustnot', ['words' => $words, 'from' => $from], $me, $key);
        });
    }

    /** It was wrong, for example the card of somebody else. The old line stays in the list, and so does the reason. */
    public function notSo(string $id, string $line, string $why, StaffMember $me): void
    {
        $this->alone(function () use ($id, $line, $why, $me): void {
            $a = $this->open($id);
            $old = ArrivalLine::query()->where(['arrival_id' => $a->id, 'kind' => 'mustnot', 'key' => $line])->firstOrFail();
            $gone = ArrivalLine::query()->where(['arrival_id' => $a->id, 'kind' => 'notso'])->get()->contains(fn (ArrivalLine $l): bool => $l->body['of'] === $line);
            $gone || $this->line($a, 'notso', ['of' => $line, 'words' => $old->body['words'], 'why' => $why], $me);
        });
    }

    /** @param  list<array{title: string, words: string}>  $body */
    public function hand(string $id, ?string $form, array $body, ?string $goes, string $key, StaffMember $me): void
    {
        $this->alone(function () use ($id, $form, $body, $goes, $key, $me): void {
            $a = $this->open($id);

            if (ArrivalHandover::query()->where('key', $key)->exists()) {
                return;
            }

            $this->waits($a) === null || throw new Refusal('A handover waits already. Take it back first.');
            ArrivalHandover::create(['arrival_id' => $a->id, 'key' => $key, 'form_id' => $form, 'body' => $body, 'goes' => $goes, 'made_by' => $me->id]);
            $this->line($a, 'asks', ['goes' => $goes ?? ''], $me);
        });
    }

    public function back(string $id, StaffMember $me): void
    {
        $this->alone(function () use ($id, $me): void {
            $a = $this->open($id);
            $h = $this->waits($a) ?? throw new Refusal('No handover waits.');
            $h->update(['back_at' => now()]);
            $this->line($a, 'back', [], $me);
        });
    }

    /** @param  int  $read  Number of the newest line on the page of this person */
    public function take(string $id, int $read, StaffMember $me): Arrival
    {
        return $this->alone(function () use ($id, $read, $me): Arrival {
            $a = $this->open($id);
            $h = $this->waits($a) ?? throw new Refusal('No handover waits. Perhaps somebody was faster.');
            $h->made_by === $me->id && throw new Refusal('Somebody else has to take over, not you.');
            $this->newest($a) > $read && throw new Refusal('Something new was written. Read it first, and then take over.');
            // The crew can still write until somebody has taken over from it.
            $a->trip_id !== null && Trip::query()->whereKey($a->trip_id)->where('state', 'on')->exists() && throw new Refusal('Nobody has taken over from the ambulance crew yet. Do that first.');
            $h->update(['taken_by' => $me->id, 'taken_at' => now()]);
            $a->update(['with_id' => $me->id, ...($h->goes === null ? [] : ['state' => 'over', 'ended_at' => now(), 'ended_by' => $me->id, 'ended_words' => $h->goes])]);
            $this->line($a, 'took', ['from' => 'colleague', 'goes' => $h->goes ?? ''], $me);
            $this->log->centre($me, 'hour.taken', ['number' => (string) $a->number, 'where' => $h->goes ?? 'stays here'], patientId: $a->patient_id);

            return $a;
        });
    }

    /** Without a handover to somebody here. Open lines are said first, and nobody ends them by accident. */
    public function off(string $id, string $why, ?string $words, bool $sure, StaffMember $me): void
    {
        $this->alone(function () use ($id, $why, $words, $sure, $me): void {
            $a = $this->open($id);
            $why === 'out' && $words === null && throw ValidationException::withMessages(['words' => 'Write who has taken over, and where this person works.']);
            $left = ArrivalTask::query()->where('arrival_id', $a->id)->whereNull('done_at')->whereNull('off_at')->count();
            $left > 0 && ! $sure && throw ValidationException::withMessages(['sure' => $left === 1 ? 'One line is still open. Look at it, and tick this.' : "{$left} lines are still open. Look at them, and tick this."]);
            $this->waits($a)?->update(['back_at' => now()]);
            $a->update(['state' => 'off', 'ended_at' => now(), 'ended_by' => $me->id, 'ended_why' => $why, 'ended_words' => $words]);
            $this->line($a, 'end', ['why' => $why, 'words' => $words ?? ''], $me);
            $this->log->centre($me, 'hour.ended', ['number' => (string) $a->number, 'why' => $this->rules->ends[$why]], patientId: $a->patient_id);
        });
    }

    /** That somebody has read the card. Never what stands on it. */
    public function looked(Arrival $a, string $why, StaffMember $me): void
    {
        $this->line($a, 'card', ['why' => $why], $me);
    }

    /**
     * For the board: what happened there stands in the same list.
     *
     * @param  array<string, string>  $body
     */
    public function tell(Arrival $a, string $kind, array $body, StaffMember $me, ?string $key = null): void
    {
        $this->line($a, $kind, $body, $me, $key);
    }

    public function newest(Arrival $a): int
    {
        return (int) ArrivalLine::query()->where('arrival_id', $a->id)->max('id');
    }

    public function waits(Arrival $a): ?ArrivalHandover
    {
        return ArrivalHandover::query()->where('arrival_id', $a->id)->whereNull('taken_at')->whereNull('back_at')->first();
    }

    /**
     * Trips that can still belong to somebody here: on the way to us, or handed over in our house today.
     *
     * @return Builder<Trip>
     */
    public static function coming(): Builder
    {
        return Trip::query()->where('to_us', true)->where(fn ($q) => $q->where('state', 'on')->orWhere(fn ($r) => $r->where('state', 'handed')->where('handed_at', '>', now()->subHours(12))));
    }

    private function intoFile(Arrival $a, int $number, string $born, StaffMember $me): Patient
    {
        $patient = Patient::query()->where('file_number', $number)->first();
        ($patient === null || $patient->birth_date !== $born) && throw new Refusal('This number and this birth date do not belong together. Look at the file once more.');
        $a->patient_id !== null && $a->patient_id !== $patient->id && throw new Refusal('This patient lies in another file already.');
        $trip = $a->trip_id === null ? null : Trip::query()->findOrFail($a->trip_id);
        $trip === null || $trip->patient_id === $patient->id || $this->trips->file($trip, $number, $born, $me);
        $a->update(['patient_id' => $patient->id, 'who' => ['name' => $patient->name(), 'age' => '', 'sex' => in_array($patient->sex, ['female', 'male'], true) ? $patient->sex : 'unknown']]);
        $this->line($a, 'file', ['number' => (string) $number], $me);
        $this->log->centre($me, 'hour.filed', ['number' => (string) $a->number, 'person' => $patient->name()], patientId: $patient->id);

        return $patient;
    }

    private function open(string $id): Arrival
    {
        $a = Arrival::query()->lockForUpdate()->findOrFail($id);

        return $a->state === 'on' ? $a : throw new Refusal('This patient is not here any more. The page can only be read.');
    }

    private function taskOf(Arrival $a, string $id): ArrivalTask
    {
        $task = ArrivalTask::query()->where('arrival_id', $a->id)->findOrFail($id);

        return $task->open() ? $task : throw new Refusal('Somebody has finished this already.');
    }

    private function room(Arrival $a, int $more): int
    {
        $many = ArrivalTask::query()->where('arrival_id', $a->id)->count();
        $many + $more > $this->rules->number('mostTasks') && throw new Refusal('Too many lines for one patient.');

        return $many;
    }

    private function known(string $key): ?Arrival
    {
        return Arrival::query()->where('key', $key)->first();
    }

    private function said(string $key): bool
    {
        return ArrivalLine::query()->where('key', $key)->exists();
    }

    /**
     * @param  Who  $who
     * @param  array<string, ?string>  $more
     */
    private function begin(string $key, array $who, string $what, string $way, Carbon $at, StaffMember $me, array $more = []): Arrival
    {
        Arrival::query()->where('state', 'on')->count() >= $this->rules->number('mostOpen') && throw new Refusal('Too many patients are open. End those who have left first.');
        $a = Arrival::create(['key' => $key, 'number' => (int) Arrival::query()->max('number') + 1, 'who' => $who, 'what' => $what, 'way' => $way, 'came_at' => $at->isFuture() ? now() : $at, 'made_by' => $me->id, 'with_id' => $me->id, 'unnamed' => $who['name'] === '', ...$more]);
        $this->line($a, 'came', ['way' => $way], $me);
        $this->log->centre($me, 'hour.came', ['number' => (string) $a->number], patientId: $a->patient_id);

        return $a;
    }

    /** @param  array<string, mixed>  $body */
    private function line(Arrival $a, string $kind, array $body, StaffMember $me, ?string $key = null): void
    {
        ArrivalLine::query()->where('arrival_id', $a->id)->count() >= $this->rules->number('mostLines') && ! in_array($kind, ['took', 'end', 'asks'], true) && throw new Refusal('This page is full. Write the rest on paper, and hand over.');
        ArrivalLine::create(['arrival_id' => $a->id, 'key' => $key ?? (string) str()->uuid(), 'kind' => $kind, 'body' => $body, 'made_by' => $me->id]);
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $work
     * @return T
     */
    private function alone(Closure $work): mixed
    {
        return DB::transaction(function () use ($work): mixed {
            DB::select('select pg_advisory_xact_lock(hashtextextended(?, 0))', ["arrivals:{$this->context->requireCentreId()}"]);

            return $work();
        });
    }
}
