<?php

declare(strict_types=1);

namespace App\Counsel;

use App\Access\Ability;
use App\Care\CareBook;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Patients\Patient;
use App\Specialists\SpecialistBook;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;

/** What a counsellor sees, and what everybody else does not. */
final readonly class CounselReport
{
    public function __construct(private SpecialistBook $book) {}

    /** For the menu: patients somebody had to talk with. */
    public function waiting(Centre $centre, StaffMember $me): int
    {
        return CounselRoom::query()->where(['counsellor_id' => $me->id, 'state' => 'on'])->where('contact_on', '<=', Country::of($centre->country)->today()->toDateString())->count();
    }

    /**
     * Without the extra lock: names and days, no word of a talk.
     *
     * @return array<string, mixed>
     */
    public function board(Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $today = $country->today();
        $guest = CounselDoor::query()->where('staff_member_id', $me->id)->whereNull('closed_at')->where('until_on', '>=', $today->toDateString())->pluck('room_id');
        $rooms = CounselRoom::query()->with(['patient' => fn ($q) => $q->withoutGlobalScope('real'), 'counsellor'])->where('state', 'on')->where(fn ($q) => $q->where('counsellor_id', $me->id)->orWhereIn('id', $guest))
            ->orderByRaw('contact_on nulls last')->orderBy('created_at')->limit(300)->get();
        // Only days, no words. The rule of the database asks who reads.
        $talks = ExtraLock::inside($me, fn (): Collection => CounselNote::query()->where('kind', 'talk')->whereNull('corrects_id')->whereIn('room_id', $rooms->pluck('id'))->get(['id', 'centre_id', 'room_id', 'day']))->groupBy('room_id');
        $rows = $rooms->map(fn (CounselRoom $r): array => [
            'id' => $r->id, 'patient' => $r->patient->name(), 'number' => $r->patient->file_number, 'phone' => $r->patient->phone, 'mine' => $r->counsellor_id === $me->id, 'with' => $r->counsellor->name, 'next' => $r->contact_on,
            'late' => $r->contact_on !== null && $r->contact_on <= $today->toDateString(), 'plan' => $r->safety_id !== null, 'talks' => count($talks->get($r->id) ?? []), 'last' => collect($talks->get($r->id) ?? [])->max('day'),
        ]);
        $months = SpecialistBook::perMonth($talks->flatten()->map(fn (CounselNote $n): string => $n->day), [], $country);

        return [
            'rows' => array_values($rows->all()), 'months' => ['labels' => $months['labels'], 'values' => $months['a']],
            'numbers' => ['late' => $rows->where('mine', true)->where('late', true)->count(), 'on' => $rows->count(), 'plans' => $rows->where('plan', true)->count(), 'month' => $months['a'][5] ?? 0],
        ];
    }

    /** May this person open the lock of this file at all? */
    public function mayRead(CounselRoom $room, StaffMember $me, Country $country): bool
    {
        return $room->counsellor_id === $me->id || CounselDoor::query()->where(['room_id' => $room->id, 'staff_member_id' => $me->id])->whereNull('closed_at')->where('until_on', '>=', $country->today()->toDateString())->exists();
    }

    /**
     * Runs inside ExtraLock::inside().
     *
     * @return array<string, mixed>
     */
    public function file(CounselRoom $room, Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $patient = $room->patient()->withoutGlobalScope('real')->firstOrFail();
        $today = $country->today()->toDateString();
        $names = StaffMember::query()->pluck('name', 'id');
        $here = fn (Carbon $at): string => $at->copy()->setTimezone($country->timezone)->format('Y-m-d H:i');
        $notes = CounselNote::query()->where('room_id', $room->id)->orderByDesc('day')->orderByDesc('created_at')->limit(300)->get();
        $old = $notes->pluck('corrects_id')->filter()->all();
        $mine = $room->counsellor_id === $me->id;
        $team = $mine ? StaffMember::query()->where('status', 'active')->whereKeyNot($me->id)->orderBy('name')->get() : new Collection;
        $plan = $room->safety_id === null ? null : CounselSafety::query()->find($room->safety_id);

        return [
            'id' => $room->id, 'patient' => $this->book->who($patient), 'with' => (string) $names->get($room->counsellor_id), 'mine' => $mine, 'state' => $room->state, 'ended' => $room->ended_at === null ? '' : $here($room->ended_at), 'next' => $room->contact_on,
            'late' => $room->contact_on !== null && $room->contact_on <= $today, 'until' => $country->today()->addDays(30)->toDateString(),
            'notes' => array_values($notes->map(fn (CounselNote $n): array => ['id' => $n->id, 'day' => $n->day, 'kind' => $n->kind, 'body' => (object) $n->body, 'by' => (string) $names->get($n->written_by), 'at' => $here($n->created_at), 'why' => $n->why, 'old' => in_array($n->id, $old, true)])->all()),
            'plan' => $plan === null ? null : $this->plan($plan, (string) $names->get($plan->made_by), $country),
            'doors' => $mine ? array_values(CounselDoor::query()->where('room_id', $room->id)->latest()->get()->map(fn (CounselDoor $d): array => ['id' => $d->id, 'name' => (string) $names->get($d->staff_member_id), 'until' => $d->until_on, 'closed' => $d->closed_at !== null, 'over' => $d->until_on < $today])->all()) : [],
            'looks' => $mine ? array_values(CounselLook::query()->where('room_id', $room->id)->latest()->limit(30)->get()->map(fn (CounselLook $l): array => ['name' => (string) $names->get($l->staff_member_id), 'at' => $here($l->created_at)])->all()) : [],
            'team' => array_values($team->filter(fn (StaffMember $m): bool => $m->may(Ability::ReadNotes))->map(fn (StaffMember $m): array => ['id' => $m->id, 'name' => $m->name])->all()),
            'counsellors' => array_values($team->filter(fn (StaffMember $m): bool => $m->may(Ability::Counsel))->map(fn (StaffMember $m): array => ['id' => $m->id, 'name' => $m->name])->all()),
        ];
    }

    /**
     * For the care team: a plan that is shared with them. Needs no extra lock, because somebody is in danger.
     *
     * @return ?array<string, mixed>
     */
    public function shared(Patient $patient, Country $country): ?array
    {
        $ids = CounselRoom::query()->whereIn('patient_id', CareBook::files($patient))->where('state', 'on')->whereNotNull('safety_id')->pluck('safety_id');
        $plan = CounselSafety::query()->whereKey($ids)->where('team', true)->latest()->first();

        return $plan === null ? null : $this->plan($plan, (string) StaffMember::query()->whereKey($plan->made_by)->value('name'), $country);
    }

    /**
     * In the file of the patient. That there are talks is no secret for the care team.
     *
     * @return ?array{key: string, title: string, words: string, path: string}
     */
    public function card(Patient $patient, Centre $centre, StaffMember $me): ?array
    {
        $rooms = CounselRoom::query()->with('counsellor')->whereIn('patient_id', CareBook::files($patient))->where('state', 'on')->get();
        $shared = $rooms->whereNotNull('safety_id')->isNotEmpty() ? $this->shared($patient, Country::of($centre->country)) : null;
        $mine = $rooms->first(fn (CounselRoom $r): bool => $this->mayRead($r, $me, Country::of($centre->country)));
        $words = $rooms->isEmpty() ? 'No talks now' : 'Talks with '.$rooms->map(fn (CounselRoom $r): string => $r->counsellor->name)->implode(' and ');

        return match (true) {
            $mine !== null => ['key' => 'counsel', 'title' => 'Counsellor', 'words' => "{$words}. Extra lock", 'path' => "/centre/counsel/{$mine->id}"],
            $shared !== null => ['key' => 'counsel', 'title' => 'Safety plan', 'words' => "{$words}. There is a safety plan for you to read", 'path' => "/centre/counsel/patients/{$patient->id}/safety"],
            $rooms->isEmpty() && $me->may(Ability::Counsel) => ['key' => 'counsel', 'title' => 'Counsellor', 'words' => 'Begin a private file', 'path' => "/centre/counsel/new/{$patient->id}"],
            $rooms->isEmpty() => null,
            default => ['key' => 'counsel', 'title' => 'Counsellor', 'words' => "{$words}. The notes are locked", 'path' => "/centre/counsel/patients/{$patient->id}/safety"],
        };
    }

    /** @return array<string, mixed> */
    private function plan(CounselSafety $p, string $by, Country $country): array
    {
        return ['id' => $p->id, ...$p->body, 'team' => $p->team, 'because' => $p->because, 'by' => $by, 'day' => $p->created_at->copy()->setTimezone($country->timezone)->toDateString()];
    }
}
