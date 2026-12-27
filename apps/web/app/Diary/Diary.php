<?php

declare(strict_types=1);

namespace App\Diary;

use App\Access\RoleBook;
use App\Activity\ActivityLog;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Claims\ClaimLink;
use App\Country\Country;
use App\Look\Looks;
use App\Messages\Messenger;
use App\Patients\Patient;
use App\Prices\Service;
use App\Queue\QueueBook;
use App\Refusal;
use App\Ways\WayBook;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Books, moves and closes visits of the current centre. */
final readonly class Diary
{
    /** PostgreSQL says this when two visits overlap. */
    private const string OVERLAP = '23P01';

    private const int DAYS_AHEAD = 365;

    /** Stands in the log when nobody of the team did it. */
    private const string PATIENT = 'A patient, online';

    public function __construct(private FreeTimes $times, private ActivityLog $log, private Messenger $messenger, private RoleBook $roles, private QueueBook $queue, private Looks $looks, private WayBook $ways) {}

    /**
     * Everybody of the care team who works here.
     *
     * @return Collection<int, StaffMember>
     */
    public function people(): Collection
    {
        $care = $this->roles->roleKeysIn('care-team');

        return StaffMember::query()->where('status', '<>', 'stopped')->oldest()->get()->toBase()->filter(fn (StaffMember $m): bool => array_intersect($m->roles, $care) !== [])->values();
    }

    public function book(BookingWish $wish, string $patientId, string $key, Centre $centre, ?StaffMember $by, ?string $link = null): Visit
    {
        $known = Visit::query()->where('key', $key)->first();

        if ($known !== null) {
            return $known;
        }

        $patient = Patient::query()->findOrFail($patientId);
        [$service, $starts, $ends] = $this->check($wish, $centre, null);
        $visit = $this->save(fn (): Visit => Visit::create([
            'patient_id' => $patient->id, 'staff_member_id' => $wish->person, 'service_id' => $service->id, 'room_id' => $wish->room,
            // The message about the booking is the reminder when the visit is tomorrow.
            'reminded_at' => $starts->lt(Country::of($centre->country)->today()->addDays(2)) ? now() : null,
            'starts_at' => $starts, 'ends_at' => $ends, 'reason' => $wish->reason === '' ? null : $wish->reason, 'key' => $key, 'booked_by' => $by?->id, 'link_id' => $link,
        ]));
        Waiting::query()->where(['patient_id' => $patient->id, 'service_id' => $service->id])->delete();
        $this->log->centre($by, 'visit.booked', ['person' => $patient->name(), ...$this->when($visit, $centre)], self::PATIENT, $patient->id);
        $this->tell('visit_booked', $visit, $patient, $centre);
        app(ClaimLink::class)->booked($patient, $visit, $centre, $by);

        return $visit;
    }

    /**
     * The doctor is available now, and a patient at home goes in. It starts this minute, so no working hours are asked.
     * The doctor has said yes before, and may be busy again a second later: then the database says no.
     */
    public function atOnce(Service $service, string $person, string $patientId, string $reason, string $key, Centre $centre, string $link): Visit
    {
        $patient = Patient::query()->findOrFail($patientId);
        $starts = now()->startOfMinute();
        $visit = $this->save(fn (): Visit => Visit::create([
            'patient_id' => $patient->id, 'staff_member_id' => $person, 'service_id' => $service->id, 'room_id' => null, 'reminded_at' => now(), 'at_once' => true,
            'starts_at' => $starts, 'ends_at' => $starts->copy()->addMinutes($service->minutes), 'reason' => $reason === '' ? null : $reason, 'key' => $key, 'booked_by' => null, 'link_id' => $link,
        ]));
        $this->log->centre(null, 'visit.at_once', ['person' => $patient->name(), ...$this->when($visit, $centre)], self::PATIENT, $patient->id);

        return $visit;
    }

    public function move(Visit $visit, BookingWish $wish, string $why, Centre $centre, ?StaffMember $by): void
    {
        if (! $visit->state->isAhead()) {
            throw new Refusal('Only a visit that has not started can be moved.');
        }

        [$service, $starts, $ends] = $this->check($wish, $centre, $visit->id);
        $before = $this->when($visit, $centre);
        $this->save(fn (): bool => $visit->update(['staff_member_id' => $wish->person, 'service_id' => $service->id, 'room_id' => $wish->room, 'starts_at' => $starts, 'ends_at' => $ends, 'reason' => $wish->reason === '' ? null : $wish->reason, 'reminded_at' => null]));
        $patient = Patient::query()->findOrFail($visit->patient_id);
        $this->log->centre($by, 'visit.moved', ['person' => $patient->name(), 'before' => "{$before['day']} {$before['time']}", ...$this->when($visit, $centre), 'why' => $why], self::PATIENT, $patient->id);
        $this->tell('visit_moved', $visit, $patient, $centre);
    }

    /** Somebody else sees the patient, at the same time. The patient hears that it stays, and that it is another person. */
    public function handOver(Visit $visit, StaffMember $to, Centre $centre, StaffMember $by): void
    {
        $here = $visit->starts_at->copy()->setTimezone(Country::of($centre->country)->timezone);
        $visit->state->isAhead() || throw new Refusal('This visit has started or is over.');
        $this->times->isFree($visit, $to->id, $here) || throw new Refusal("{$to->name} is not free then.");
        $this->save(fn (): bool => $visit->update(['staff_member_id' => $to->id]));
        $patient = Patient::query()->withoutGlobalScope('real')->findOrFail($visit->patient_id);
        $this->log->centre($by, 'visit.given', ['person' => $patient->name(), ...$this->when($visit, $centre), 'colleague' => $to->name], patientId: $patient->id);
        $this->tell('visit_person', $visit, $patient, $centre);
    }

    public function cancel(Visit $visit, string $why, Centre $centre, ?StaffMember $by): void
    {
        if (! $visit->state->isAhead()) {
            throw new Refusal('Only a visit that has not started can be cancelled.');
        }

        $visit->update(['state' => VisitState::Cancelled, 'cancelled_because' => $why]);
        $patient = Patient::query()->findOrFail($visit->patient_id);
        $this->log->centre($by, 'visit.cancelled', ['person' => $patient->name(), ...$this->when($visit, $centre), 'why' => $why], self::PATIENT, $patient->id);
        $this->tell('visit_cancelled', $visit, $patient, $centre);
    }

    /** Arrived, with the doctor, done, or missed. */
    public function step(Visit $visit, VisitState $to, Centre $centre, ?StaffMember $by): void
    {
        $visit = Visit::query()->lockForUpdate()->findOrFail($visit->id);

        if ($visit->state === $to) {
            return;
        }

        if (! in_array($to, $visit->state->next(), true)) {
            throw new Refusal('Somebody else has changed this visit. Look at it again.');
        }

        if ($visit->walk_in && $to === VisitState::Booked) {
            throw new Refusal('This person had no appointment. If they have left, tap Did not come.');
        }

        $zone = Country::of($centre->country)->timezone;

        if ($to === VisitState::Arrived && $visit->state === VisitState::Booked && ! $visit->starts_at->copy()->setTimezone($zone)->isSameDay(now($zone))) {
            throw new Refusal('This visit is on another day. Move it first.');
        }

        if ($to === VisitState::Missed && $visit->starts_at->isFuture()) {
            throw new Refusal('The visit has not started yet. To take it out, use Cancel.');
        }

        $this->ways->hold($visit, $to, $centre);
        $times = match ($to) {
            VisitState::Booked => ['arrived_at' => null],
            VisitState::Arrived => $visit->state === VisitState::Inside ? ['inside_at' => null] : ['arrived_at' => now()],
            VisitState::Inside => $visit->state === VisitState::Done ? ['done_at' => null] : ['inside_at' => now()],
            VisitState::Done => ['done_at' => now()],
            default => [],
        };
        // Back from "missed": the time may have been given to somebody else by now.
        $this->save(fn (): bool => $visit->update(['state' => $to, ...$times]));
        $this->queue->follow($visit, Country::of($centre->country), $by === null);
        $to === VisitState::Arrived && $this->ways->begin($visit, $centre);
        $this->log->centre($by, $to === VisitState::Booked ? 'visit.booked_again' : 'visit.'.$to->value, ['person' => Patient::query()->findOrFail($visit->patient_id)->name(), ...$this->when($visit, $centre)], self::PATIENT, $visit->patient_id);
    }

    /**
     * People on the waiting list who could take this time. Who waits longest is first.
     *
     * @return Collection<int, Waiting>
     */
    public function couldTake(Visit $freed, Centre $centre): Collection
    {
        if ($freed->starts_at->isPast()) {
            return collect();
        }

        $here = $freed->starts_at->copy()->setTimezone(Country::of($centre->country)->timezone);
        $minutes = (int) $freed->starts_at->diffInMinutes($freed->ends_at);

        return Waiting::query()->with(['patient', 'service'])->where('until', '>=', $here->toDateString())->where('patient_id', '<>', $freed->patient_id)
            ->where(fn ($q) => $q->whereNull('staff_member_id')->orWhere('staff_member_id', $freed->staff_member_id))
            ->whereIn('part', ['any', $here->hour < 12 ? 'morning' : 'afternoon'])->oldest()->get()->toBase()
            ->filter(fn (Waiting $w): bool => $w->service->offered && $w->service->minutes <= $minutes)->take(5)->values();
    }

    public function offer(Waiting $waiting, Visit $freed, Centre $centre, StaffMember $by): void
    {
        $when = $this->when($freed, $centre);
        $this->messenger->toPatient('time_free', ['centre' => $this->looks->of($centre)->messageName(), 'day' => $when['day'], 'time' => $when['time']], $waiting->patient);
        $waiting->update(['offered_at' => now()]);
        $this->log->centre($by, 'visit.offered', ['person' => $waiting->patient->name(), ...$when], patientId: $waiting->patient_id);
    }

    /** @return array{day: string, time: string} */
    public function when(Visit $visit, Centre $centre): array
    {
        $here = $visit->starts_at->copy()->setTimezone(Country::of($centre->country)->timezone);

        return ['day' => $here->format('D j M'), 'time' => $here->format('H:i')];
    }

    /** Sent only when the patient said yes to messages. No doctor and no service: they can tell about an illness. */
    public function tell(string $template, Visit $visit, Patient $patient, Centre $centre): bool
    {
        if ($patient->messages !== 'yes' || $patient->phone === null || $visit->starts_at->isPast()) {
            return false;
        }

        $this->messenger->toPatient($template, ['centre' => $this->looks->of($centre)->messageName(), ...$this->when($visit, $centre)], $patient);

        return true;
    }

    /** @return array{Service, Carbon, Carbon} */
    private function check(BookingWish $wish, Centre $centre, ?string $moving): array
    {
        $country = Country::of($centre->country);
        $service = Service::query()->where('offered', true)->find($wish->service) ?? throw new Refusal('This service is no longer offered. Choose another one.');

        if (! $this->people()->contains(fn (StaffMember $m): bool => $m->id === $wish->person)) {
            throw new Refusal('This person no longer works here. Choose another one.');
        }

        if ($wish->room !== null && ! Room::query()->whereKey($wish->room)->where('active', true)->exists()) {
            throw new Refusal('This room is no longer used. Choose another one.');
        }

        if ($wish->day > $country->today()->addDays(self::DAYS_AHEAD)->toDateString()) {
            throw new Refusal('Choose a day within one year.');
        }

        if (! in_array($wish->time, $this->times->on($wish->day, [$wish->person], $service->minutes, $country->timezone, $moving, $service->kind === 'video')[$wish->person], true)) {
            throw new Refusal('This time is not free any more. Choose another one.');
        }

        $starts = Carbon::parse("{$wish->day} {$wish->time}", $country->timezone);

        return [$service, $starts->copy()->utc(), $starts->copy()->addMinutes($service->minutes)->utc()];
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $work
     * @return T
     */
    private function save(Closure $work): mixed
    {
        try {
            // Its own savepoint: after a refusal the rest of the request can still talk to the database.
            return DB::transaction($work);
        } catch (QueryException $e) {
            if ($e->getCode() !== self::OVERLAP) {
                throw $e;
            }

            throw new Refusal(match (true) {
                str_contains($e->getMessage(), 'one_visit_per_room') => 'The room is taken at this time. Choose another room or time.',
                str_contains($e->getMessage(), 'one_visit_per_patient') => 'This patient has another visit at this time.',
                default => 'Somebody just took this time. Choose another one.',
            });
        }
    }
}
