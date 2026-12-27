<?php

declare(strict_types=1);

namespace App\Staff;

use App\Access\Ability;
use App\Access\RoleBook;
use App\Activity\ActivityLog;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Counsel\CounselRoom;
use App\Country\Country;
use App\Diary\DaysAway;
use App\Diary\Diary;
use App\Diary\Visit;
use App\Diary\VisitState;
use App\FollowUps\FollowDesk;
use App\FollowUps\FollowUp;
use App\Look\Looks;
use App\Messages\Messenger;
use App\Patients\Patient;
use App\PhoneDesk\PhoneBook;
use App\PhoneDesk\PhoneCall;
use App\Refusal;
use App\Rounds\Round;
use App\Rounds\RoundBook;
use App\Updates\Updates;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** The work of somebody who is away or leaves, line by line, and who takes it over. */
final readonly class HandOver
{
    public function __construct(private Diary $diary, private RoleBook $roles, private RoundBook $rounds, private PhoneBook $phones, private Messenger $messenger, private Looks $looks, private ActivityLog $log, private Updates $updates, private FollowDesk $follow) {}

    /**
     * What stands in this time and still has nobody else. That a private talk waits is told, never with whom.
     *
     * @return list<array{id: string, kind: string, day: string, time: string, patient: ?string, words: string}>
     */
    public function lines(StaffMember $of, string $first, string $last, Country $country, StaffMember $me): array
    {
        $names = $me->may(Ability::SeePatients);
        $from = max($first, $country->today()->toDateString());
        $visits = Visit::query()->with(['patient' => fn ($q) => $q->withoutGlobalScope('real')])->where(['staff_member_id' => $of->id, 'state' => VisitState::Booked])
            ->where('starts_at', '>=', Carbon::parse($from, $country->timezone)->max(now()))->where('starts_at', '<', Carbon::parse($last, $country->timezone)->addDay())->orderBy('starts_at')->limit(200)->get();
        $rounds = Round::query()->with(['patient' => fn ($q) => $q->withoutGlobalScope('real')])->where(['staff_member_id' => $of->id, 'state' => 'plan'])->whereBetween('day', [$from, $last])->orderBy('day')->limit(200)->get();
        $calls = PhoneCall::query()->with(['patient' => fn ($q) => $q->withoutGlobalScope('real')])->where(['owner_id' => $of->id, 'state' => 'open'])->where('about', '<>', 'cover')->where('next_on', '<=', $last)->orderBy('next_on')->limit(200)->get();
        $todo = FollowUp::query()->with(['patient' => fn ($q) => $q->withoutGlobalScope('real')])->where('for_id', $of->id)->whereNull('done_at')->where('due_on', '<=', $last)->orderBy('due_on')->limit(200)->get();

        return [
            ...array_values($visits->map(function (Visit $v) use ($country, $names): array {
                $here = $v->starts_at->copy()->setTimezone($country->timezone);

                return ['id' => $v->id, 'kind' => 'visit', 'day' => $here->toDateString(), 'time' => $here->format('H:i'), 'patient' => $names ? $v->patient->name() : null, 'words' => ''];
            })->all()),
            ...array_values($rounds->map(fn (Round $r): array => ['id' => $r->id, 'kind' => 'round', 'day' => $r->day, 'time' => '', 'patient' => $names ? $r->patient->name() : null, 'words' => ''])->all()),
            ...array_values($this->talks($of, $last)->map(fn (CounselRoom $t): array => ['id' => $t->id, 'kind' => 'talk', 'day' => (string) $t->contact_on, 'time' => '', 'patient' => null, 'words' => 'A contact that was promised. The notes stay locked'])->all()),
            ...array_values($calls->map(fn (PhoneCall $c): array => ['id' => $c->id, 'kind' => 'call', 'day' => (string) $c->next_on, 'time' => '', 'patient' => $names ? ($c->name ?? $c->patient?->name()) : null, 'words' => ''])->all()),
            ...array_values($todo->map(fn (FollowUp $f): array => ['id' => $f->id, 'kind' => 'follow', 'day' => $f->due_on, 'time' => '', 'patient' => $names ? $f->patient->name() : null, 'words' => $me->may(Ability::FollowUp) ? $f->title : ''])->all()),
        ];
    }

    /**
     * Who is here in this time, and what each may take over. A visit goes only to somebody with the same role in the care team.
     *
     * @return list<array{id: string, name: string, roles: string, can: list<string>}>
     */
    public function colleagues(StaffMember $of, string $first, string $last): array
    {
        $diary = $this->diary->people()->map(fn (StaffMember $m): string => $m->id)->all();

        return array_values(StaffMember::query()->where('status', 'active')->whereKeyNot($of->id)->whereNotIn('id', $this->awayBetween($first, $last))->get()->sortBy('name')->map(fn (StaffMember $m): array => [
            'id' => $m->id, 'name' => $m->name, 'roles' => implode(', ', array_map($this->roles->title(...), $m->roles)),
            'can' => array_values(array_filter([
                in_array($m->id, $diary, true) && $this->sameCare($of, $m) ? 'visit' : null, $m->may(Ability::GoRound) ? 'round' : null,
                $m->may(Ability::Counsel) ? 'talk' : null, $m->may(Ability::SeeCalls) ? 'call' : null, $m->may(Ability::FollowUp) ? 'follow' : null,
            ])),
        ])->filter(fn (array $m): bool => $m['can'] !== [])->all());
    }

    /**
     * Each line on its own: what does not fit stays where it is, with the reason.
     *
     * @param  list<string>  $ids
     * @return array{given: int, stopped: list<string>}
     */
    public function give(StaffMember $of, string $first, string $last, array $ids, string $to, Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $next = collect($this->colleagues($of, $first, $last))->firstWhere('id', $to) ?? throw ValidationException::withMessages(['to' => 'This colleague is away too, or does not do this work.']);
        $colleague = StaffMember::query()->findOrFail($to);
        $given = 0;
        $stopped = [];

        foreach (collect($this->lines($of, $first, $last, $country, $me))->whereIn('id', $ids) as $line) {
            $name = Carbon::parse($line['day'])->format('j M').($line['time'] === '' ? '' : ", {$line['time']}");

            try {
                in_array($line['kind'], $next['can'], true) || throw new Refusal("{$colleague->name} does not do this kind of work.");
                // A line that is refused must not take the others with it.
                DB::transaction(fn () => match ($line['kind']) {
                    'visit' => $this->diary->handOver(Visit::query()->lockForUpdate()->findOrFail($line['id']), $colleague, $centre, $me),
                    'round' => $this->rounds->move(Round::query()->findOrFail($line['id']), $to, $line['day'], $country, $me),
                    'follow' => $this->follow->hand($line['id'], $to, $centre, $me, false),
                    'call' => $this->phones->give(PhoneCall::query()->findOrFail($line['id']), $colleague, $me),
                    default => $this->talk(CounselRoom::query()->findOrFail($line['id']), $of, $colleague, $centre, $me),
                });
                $given++;
            } catch (Refusal $refusal) {
                $stopped[] = "{$name}: {$refusal->getMessage()}";
            }
        }

        if ($given > 0) {
            $this->log->centre($me, 'staff.cover', ['person' => $of->name, 'colleague' => $colleague->name, 'number' => (string) $given]);
            $colleague->id === $me->id || $this->messenger->toStaff('cover_asked', ['centre' => $this->looks->of($centre)->messageName(), 'day' => Carbon::parse(max($first, $country->today()->toDateString()))->format('j F Y'), 'link' => route('centre.home')], $colleague->phone);
        }

        return ['given' => $given, 'stopped' => $stopped];
    }

    /** @return list<string> Who is away on any day of this time */
    public function awayBetween(string $first, string $last): array
    {
        return array_values(array_unique([
            ...StaffLeave::query()->where('state', 'yes')->where('first_day', '<=', $last)->where('last_day', '>=', $first)->pluck('staff_member_id')->all(),
            ...DaysAway::query()->where('first_day', '<=', $last)->where('last_day', '>=', $first)->pluck('staff_member_id')->all(),
        ]));
    }

    /** The colleague gets a call to make, and nothing of what stands behind the lock. */
    private function talk(CounselRoom $room, StaffMember $of, StaffMember $to, Centre $centre, StaffMember $me): void
    {
        $this->updates->has(PhoneBook::UPDATE, $centre) || throw new Refusal('For this, Calls has to be turned on first.');
        $patient = Patient::query()->withoutGlobalScope('real')->findOrFail($room->patient_id);
        $this->phones->cover($patient, $of, $to, (string) $room->contact_on, Country::of($centre->country), $me);
    }

    /** @return Collection<int, CounselRoom> Contacts until the last day that nobody has taken over */
    private function talks(StaffMember $of, string $last): Collection
    {
        $rooms = CounselRoom::query()->where(['counsellor_id' => $of->id, 'state' => 'on'])->where('contact_on', '<=', $last)->orderBy('contact_on')->limit(200)->get()->toBase();
        $taken = PhoneCall::query()->where('about', 'cover')->whereIn('patient_id', $rooms->pluck('patient_id'))->get(['id', 'centre_id', 'patient_id', 'next_on'])->groupBy('patient_id');

        return $rooms->reject(fn (CounselRoom $r): bool => (string) $taken->get($r->patient_id)?->max('next_on') >= (string) $r->contact_on)->values();
    }

    private function sameCare(StaffMember $a, StaffMember $b): bool
    {
        return array_intersect($a->roles, $b->roles, $this->roles->roleKeysIn('care-team')) !== [];
    }
}
