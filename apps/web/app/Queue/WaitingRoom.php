<?php

declare(strict_types=1);

namespace App\Queue;

use App\Activity\ActivityLog;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Claims\ClaimLink;
use App\Country\Country;
use App\Diary\Diary;
use App\Diary\Room;
use App\Diary\Visit;
use App\Diary\VisitState;
use App\Patients\Patient;
use App\Prices\Service;
use App\Refusal;
use App\Ways\WayBook;

/** What the team does with the queue: add somebody without an appointment, call, say who cannot wait. */
final readonly class WaitingRoom
{
    public function __construct(private QueueBook $book, private Diary $diary, private ActivityLog $log, private WayBook $ways) {}

    /** @param  ?string  $personId  Null: whoever is free first. */
    public function walkIn(string $patientId, string $serviceId, ?string $personId, Urgency $urgency, string $because, string $key, Centre $centre, StaffMember $by): Place
    {
        $country = Country::of($centre->country);
        $known = Visit::query()->where('key', $key)->first();

        if ($known !== null) {
            return Place::query()->where('visit_id', $known->id)->firstOrFail();
        }

        $patient = Patient::query()->lockForUpdate()->findOrFail($patientId);
        $service = Service::query()->where('offered', true)->find($serviceId) ?? throw new Refusal('This service is no longer offered. Choose another one.');
        $this->refuseTwice($patient, $country);
        $people = $this->diary->people();
        $person = $personId === null ? $this->shortestQueue($country) : $people->firstWhere('id', $personId);
        $person ?? throw new Refusal($people->isEmpty() ? 'Invite a doctor or nurse first.' : 'This person no longer works here. Choose another one.');

        $visit = Visit::create([
            'patient_id' => $patient->id, 'staff_member_id' => $person->id, 'service_id' => $service->id, 'starts_at' => now(), 'ends_at' => now()->addMinutes($service->minutes),
            'state' => VisitState::Arrived, 'arrived_at' => now(), 'walk_in' => true, 'key' => $key, 'booked_by' => $by->id,
        ]);
        $place = $this->book->give($visit, $country, $personId === null, false);
        $this->ways->begin($visit, $centre);
        app(ClaimLink::class)->booked($patient, $visit, $centre, $by);
        $this->log->centre($by, 'queue.walk_in', ['person' => $patient->name(), 'number' => (string) $place->number], patientId: $patient->id);
        $urgency === Urgency::Normal || $this->urgent($place, $urgency, $because, $by);

        return $place;
    }

    public function call(Place $place, ?string $roomId, Centre $centre, StaffMember $by): void
    {
        $place = $this->waiting($place);
        $room = $roomId === null ? null : (Room::query()->where('active', true)->lockForUpdate()->find($roomId) ?? throw new Refusal('This room is no longer used. Choose another one.'));

        if ($room !== null && $this->book->inside(Country::of($centre->country))->contains(fn (Place $p): bool => $p->room_id === $room->id)) {
            throw new Refusal("Somebody is still in {$room->name}. Finish that visit first, or choose another room.");
        }

        if ($place->anyone && $this->diary->people()->contains(fn (StaffMember $m): bool => $m->id === $by->id)) {
            $place->visit->update(['staff_member_id' => $by->id]);
        }

        $place->update(['called_at' => now(), 'room_id' => $room?->id]);
        $this->diary->step($place->visit, VisitState::Inside, $centre, $by);
    }

    /** The number shows on the screen once more. */
    public function again(Place $place): void
    {
        $this->inside($place)->update(['called_at' => now()]);
    }

    /** Called, but nobody came. The person keeps the number and waits behind the others with the same urgency. */
    public function notThere(Place $place, Centre $centre, StaffMember $by): void
    {
        $place = $this->inside($place);
        $this->diary->step($place->visit, VisitState::Arrived, $centre, $by);
        $place->update(['due_at' => now(), 'skipped' => min(99, $place->skipped + 1), 'called_at' => null, 'room_id' => null]);
    }

    public function urgent(Place $place, Urgency $urgency, string $because, StaffMember $by): void
    {
        $place = $this->waiting($place);

        if ($urgency !== Urgency::Normal && $because === '') {
            throw new Refusal('Type in a few words why this person cannot wait.');
        }

        $before = $place->urgency;
        $place->update(['urgency' => $urgency, 'urgent_because' => $urgency === Urgency::Normal ? null : $because]);
        $this->log->centre($by, 'queue.urgency', ['person' => $place->visit->patient->name(), 'before' => $before->title(), 'now' => $urgency->title(), 'why' => $because], patientId: $place->visit->patient_id);
    }

    /** Locked, so two doctors never call the same person. */
    private function waiting(Place $place): Place
    {
        return $this->in($place, VisitState::Arrived, 'Somebody else has called this person already.');
    }

    private function inside(Place $place): Place
    {
        return $this->in($place, VisitState::Inside, 'This visit has gone on already. Look at the queue again.');
    }

    private function in(Place $place, VisitState $state, string $otherwise): Place
    {
        $place = Place::query()->lockForUpdate()->with('visit.patient')->findOrFail($place->id);

        return $place->visit->state === $state ? $place : throw new Refusal($otherwise);
    }

    private function refuseTwice(Patient $patient, Country $country): void
    {
        $today = Visit::query()->where('patient_id', $patient->id)->where('starts_at', '>=', $country->today())->where('starts_at', '<', $country->today()->addDay())->whereIn('state', [VisitState::Booked, VisitState::Arrived, VisitState::Inside])->orderBy('starts_at')->first();

        if ($today === null) {
            return;
        }

        throw new Refusal($today->state === VisitState::Booked
            ? "{$patient->name()} is booked today at {$today->starts_at->copy()->setTimezone($country->timezone)->format('H:i')}. Open that visit and tap Has arrived."
            : "{$patient->name()} is in the queue already.");
    }

    private function shortestQueue(Country $country): ?StaffMember
    {
        $waiting = $this->book->waiting($country)->countBy(fn (Place $p): string => $p->visit->staff_member_id);

        return $this->diary->people()->sortBy(fn (StaffMember $m): int => $waiting[$m->id] ?? 0)->first();
    }
}
