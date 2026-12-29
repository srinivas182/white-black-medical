<?php

declare(strict_types=1);

namespace App\Ambulances;

use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Look\Looks;
use App\Patients\Patient;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** What the centre sees, and what the service sees. A service reads who the patient is only while it is on this trip. */
final readonly class AmbulancePages
{
    private const array DONE = ['asked' => 'Request to answer', 'taken' => 'Answer to the door', 'there' => 'At the door', 'left' => 'On the road', 'arrived' => 'Arrival to handover'];

    public function __construct(private AmbulanceRules $rules, private AmbulanceDesk $desk, private AmbulanceRoom $room, private Looks $looks) {}

    /** For the menu: open requests that nobody has taken. */
    public function waiting(): int
    {
        return AmbulanceAsk::query()->where('state', 'asked')->count();
    }

    /** @return array<string, mixed> */
    public function board(Centre $centre, bool $keeps): array
    {
        $country = Country::of($centre->country);
        $from = Carbon::now($country->timezone)->startOfWeek()->subWeeks($this->rules->number('weeks') - 1);
        $asks = AmbulanceAsk::query()->where(fn ($q) => $q->whereNull('ended_at')->orWhere('created_at', '>=', $from->copy()->utc()))->orderByDesc('created_at')->limit(2000)->get()->toBase();
        $open = $asks->whereNull('ended_at');
        $sends = $this->sends($open->pluck('id'));
        $weeks = array_map(fn (int $i): Carbon => $from->copy()->addWeeks($i), range(0, $this->rules->number('weeks') - 1));
        $of = fn (Carbon $w, string $state): int => $asks->where('state', $state)->filter(fn (AmbulanceAsk $a): bool => $a->created_at->gte($w) && $a->created_at->lt($w->copy()->addWeek()))->count();
        $services = $this->names($asks->pluck('service_id'));

        return [
            'at' => $this->time(now(), $country), 'emergency' => $country->emergency, 'keeps' => $keeps, 'services' => $this->desk->links($centre)->count(),
            // Nobody has answered comes first, the longest wait on top.
            'open' => array_values($open->sortBy(fn (AmbulanceAsk $a): string => ($a->state === 'asked' ? '0' : '1').$a->created_at->toIso8601String())->map(fn (AmbulanceAsk $a): array => [...$this->row($a, $country, $services), 'name' => $a->who['name'], 'asked' => $this->counts($sends->get($a->id) ?? new Collection)])->all()),
            'old' => array_values($asks->whereNotNull('ended_at')->where('created_at', '>=', now()->subDays($this->rules->number('listDays')))->take(40)->map(fn (AmbulanceAsk $a): array => [...$this->row($a, $country, $services), 'name' => $a->who['name']])->all()),
            'parts' => $this->parts($asks->where('state', 'handed')->where('created_at', '>=', now()->subDays($this->rules->number('listDays')))),
            'weeks' => ['labels' => array_map(fn (Carbon $w): string => $w->format('j M'), $weeks), 'done' => array_map(fn (Carbon $w): int => $of($w, 'handed'), $weeks), 'off' => array_map(fn (Carbon $w): int => $of($w, 'off'), $weeks)],
        ];
    }

    /** @return array<string, mixed> */
    public function form(Centre $centre, StaffMember $me, ?Patient $patient): array
    {
        return [
            'emergency' => Country::of($centre->country)->emergency, 'now' => $this->time(now(), Country::of($centre->country)), 'me' => ['name' => $me->name, 'phone' => (string) $me->phone],
            'services' => array_values($this->desk->links($centre)->map(fn (AmbulanceLink $l): array => ['id' => (string) $l->service_id, 'name' => $l->name])->all()), 'places' => $this->places(),
            'patient' => $patient === null ? null : ['file' => $patient->file_number, 'name' => $patient->name(), 'born' => $patient->birth_date],
        ];
    }

    /** @return array<string, mixed> */
    public function one(string $id, Centre $centre): array
    {
        $country = Country::of($centre->country);
        $a = AmbulanceAsk::query()->findOrFail($id);
        $sends = $this->sends(new Collection([$a->id]))->get($a->id) ?? new Collection;
        $services = AmbulanceService::query()->whereIn('id', $sends->pluck('service_id'))->get()->keyBy('id');
        $team = $a->running() && $a->team_id !== null ? AmbulanceTeam::query()->find($a->team_id) : null;
        $goal = in_array($a->state, ['left', 'arrived'], true) ? $a->to_place : $a->from_place;

        return [
            ...$this->row($a, $country, $services->map(fn (AmbulanceService $s): string => $s->name)), 'emergency' => $country->emergency, 'who' => $a->who, 'words' => $a->words, 'call' => $a->call, 'patient' => $a->patient_id,
            'sends' => array_values($sends->map(fn (object $s): array => ['name' => $services[$s->service_id]->name, 'phone' => $services[$s->service_id]->phone, 'state' => $s->state])->all()),
            // Only while it drives for us, and never without the age of the place.
            'near' => $team === null || $team->busy_for !== $a->id || $team->spot_at === null || ($km = AmbulanceRules::far($team->lat, $team->long, $goal['lat'], $goal['long'])) === null ? null : ['km' => $km, 'minutes' => (int) $team->spot_at->diffInMinutes(now())],
            'steps' => array_values(AmbulanceStep::query()->where('ask_id', $a->id)->orderBy('id')->get()->map(fn (AmbulanceStep $s): array => $this->step($s, $country, $s->service_id === null ? null : ($services[$s->service_id]->name ?? null)))->all()),
        ];
    }

    /** @return array<string, mixed> */
    public function keep(Centre $centre): array
    {
        $country = Country::of($centre->country);
        $today = $country->today()->toDateString();
        $links = AmbulanceLink::query()->orderByDesc('created_at')->limit(100)->get()->toBase();
        $services = AmbulanceService::query()->whereIn('id', $links->pluck('service_id')->filter())->get()->keyBy('id');
        $done = AmbulanceAsk::query()->where('state', 'handed')->where('created_at', '>=', now()->subDays($this->rules->number('listDays')))->get(['id', 'service_id', 'centre_id'])->countBy('service_id');
        $days = $this->rules->number('invitationDays');

        return ['today' => $today, 'places' => $this->places(), 'links' => array_values($links->sortBy(fn (AmbulanceLink $l): int => ['on' => 0, 'invited' => 1, 'stopped' => 2][$l->state])->map(fn (AmbulanceLink $l): array => [
            'id' => $l->id, 'name' => $l->name, 'service' => $l->service_id === null ? null : ($services[$l->service_id]->name ?? null), 'phone' => $l->service_id === null ? $l->phone : ($services[$l->service_id]->phone ?? null), 'person' => $l->person, 'licence' => $l->licence_until, 'ended' => $l->licence_until < $today,
            'state' => $l->state === 'invited' && $l->created_at->copy()->addDays($days)->isPast() ? 'old' : $l->state, 'trips' => $l->service_id === null ? 0 : (int) ($done[$l->service_id] ?? 0),
        ])->all())];
    }

    /** @return array<string, mixed> What the control room sees. A crew sees its own trips. */
    public function room(AmbulancePerson $me): array
    {
        $sends = DB::table('ambulance_sends')->where('service_id', $me->service_id)->where(fn ($q) => $q->whereIn('state', ['open', 'taken'])->orWhere('created_at', '>', now()->subDays($this->rules->number('listDays'))))->orderByDesc('created_at')->limit(500)->get();
        $teams = $this->teams($me->service_id);
        $rows = [];

        foreach ($sends->groupBy('for_centre_id') as $centreId => $of) {
            $found = $this->room->inside((string) $centreId, function (Centre $centre) use ($me, $of, $teams): array {
                if (! $this->room->linked($me->service_id)) {
                    return [];
                }

                $country = Country::of($centre->country);
                $states = $of->pluck('state', 'ask_id');
                $name = $this->looks->of($centre)->name();

                return array_values(AmbulanceAsk::query()->whereIn('id', $of->pluck('ask_id'))->get()->toBase()
                    ->filter(fn (AmbulanceAsk $a): bool => $me->room() || ($me->team_id !== null && $a->team_id === $me->team_id && $states[$a->id] !== 'open'))
                    ->map(fn (AmbulanceAsk $a): array => [...$this->seen($a, (string) $states[$a->id], $country), 'centre' => $name, 'teams' => $states[$a->id] === 'open' ? array_slice($this->rank($teams, $a), 0, 3) : []])->all());
            });
            is_array($found) && array_push($rows, ...$found);
        }

        $rows = new Collection($rows);
        $ended = $rows->whereIn('is', ['ended', 'no', 'gone']);

        return [
            'at' => $this->time(now(), Country::here()), 'room' => $me->room(), 'emergency' => Country::here()->emergency,
            'open' => array_values($rows->where('is', 'open')->sortBy('created')->all()), 'mine' => array_values($rows->where('is', 'taken')->sortBy(fn (array $r): string => $r['for'] ?? '')->all()), 'old' => array_values($ended->sortByDesc('created')->take(40)->all()),
            'numbers' => ['free' => $teams->filter(fn (AmbulanceTeam $t): bool => $t->on && $t->busy_for === null)->count(), 'on' => $teams->where('on', true)->count(), 'done' => $ended->where('is', 'ended')->where('state', 'handed')->count(), 'no' => $ended->where('is', 'no')->count(), 'gone' => $ended->where('is', 'gone')->count()],
            'team' => $me->team_id === null ? null : (($t = $teams->firstWhere('id', $me->team_id)) === null ? null : $this->team($t)),
        ];
    }

    /**
     * One trip for the service that is on it. Null: it is over, or it is not theirs. Then nothing about the patient is read.
     *
     * @return ?array<string, mixed>
     */
    public function trip(string $id, AmbulancePerson $me): ?array
    {
        $send = DB::table('ambulance_sends')->where(['ask_id' => $id, 'service_id' => $me->service_id])->first();
        $teams = $this->teams($me->service_id);
        $page = $send === null ? null : $this->room->inside((string) $send->for_centre_id, function (Centre $centre) use ($id, $me, $send, $teams): array {
            $a = $this->room->linked($me->service_id) ? AmbulanceAsk::query()->find($id) : null;

            if ($a === null || (! $me->room() && ($me->team_id === null || $a->team_id !== $me->team_id))) {
                return [];
            }

            $country = Country::of($centre->country);
            $on = $send->state === 'taken' && $a->running() && $a->service_id === $me->service_id;
            $on && $this->room->looked($a, $me);
            // Their own steps and those of the centre. Never what another service did.
            $steps = AmbulanceStep::query()->where('ask_id', $a->id)->where('kind', '<>', 'read')->where(fn ($q) => $q->where('side', 'centre')->orWhere('service_id', $me->service_id))->orderBy('id')->get();

            return [
                ...$this->seen($a, (string) $send->state, $country, $on), 'centre' => $this->looks->of($centre)->name(), 'emergency' => $country->emergency, 'room' => $me->room(),
                'person' => $on ? ['who' => $a->who, 'words' => $a->words, 'call' => $a->call] : null,
                'steps' => array_values($steps->map(fn (AmbulanceStep $s): array => $on ? $this->step($s, $country, null) : ['id' => $s->id, 'kind' => $s->kind, 'side' => $s->side, 'by' => null, 'service' => null, 'words' => null, 'at' => $this->time($s->created_at, $country)])->all()),
                'teams' => $me->room() && ($send->state === 'open' || in_array($a->state, ['taken', 'way'], true)) && $send->state !== 'ended' ? $this->rank($teams, $a) : [],
            ];
        });

        return is_array($page) && $page !== [] ? $page : null;
    }

    /** @return array<string, mixed> */
    public function crew(AmbulancePerson $me): array
    {
        $teams = $this->teams($me->service_id);
        $people = AmbulancePerson::query()->where('service_id', $me->service_id)->where('state', '<>', 'stopped')->orderBy('id')->get()->toBase();
        $names = $teams->pluck('name', 'id');

        return ['me' => $me->id, 'teams' => array_values($teams->map(fn (AmbulanceTeam $t): array => [...$this->team($t), 'crew' => array_values($people->where('team_id', $t->id)->map(fn (AmbulancePerson $p): string => $p->name)->all())])->all()),
            'people' => array_values($people->sortBy(fn (AmbulancePerson $p): string => mb_strtolower($p->name))->map(fn (AmbulancePerson $p): array => ['id' => $p->id, 'name' => $p->name, 'role' => $p->role, 'team' => $p->team_id === null ? null : $names->get($p->team_id), 'state' => $p->state === 'active' ? 'active' : ($p->mayEnter($this->rules->number('invitationDays')) ? 'invited' : 'old')])->all())];
    }

    /** @return Collection<int, AmbulanceTeam> */
    private function teams(string $service): Collection
    {
        return AmbulanceTeam::query()->where(['service_id' => $service, 'gone' => false])->orderBy('name')->orderBy('id')->get()->toBase();
    }

    /** @return array<string, mixed> */
    private function team(AmbulanceTeam $t): array
    {
        return ['id' => $t->id, 'name' => $t->name, 'level' => $t->level, 'can' => $t->can, 'state' => ! $t->on ? 'off' : ($t->busy_for === null ? 'free' : 'busy'), 'spot' => $t->spot_at === null ? null : (int) $t->spot_at->diffInMinutes(now())];
    }

    /**
     * Who can do it and is free comes first, the nearest on top. A place that nobody shared is said, and not guessed.
     *
     * @param  Collection<int, AmbulanceTeam>  $teams
     * @return list<array<string, mixed>>
     */
    private function rank(Collection $teams, AmbulanceAsk $a): array
    {
        return array_values($teams->map(function (AmbulanceTeam $t) use ($a): array {
            $row = $this->team($t);
            $own = $t->busy_for === $a->id;
            $fits = match (true) {
                ! $this->rules->able($a->level, $a->can, $t->level, $t->can) => 'cannot', $a->for_at !== null || $own => 'yes', default => $row['state'] === 'free' ? 'yes' : $row['state'],
            };

            return [...$row, 'fits' => $fits, 'km' => AmbulanceRules::far($t->lat, $t->long, $a->from_place['lat'], $a->from_place['long']), 'chosen' => $a->team_id === $t->id];
        })->sortBy(fn (array $r): string => sprintf('%d%010.1f%s', ['yes' => 0, 'busy' => 1, 'off' => 2, 'cannot' => 3][$r['fits']], $r['km'] ?? 99999, $r['name']))->all());
    }

    /**
     * What any service that was asked may see. Nothing about a patient stands here.
     *
     * @return array<string, mixed>
     */
    private function seen(AmbulanceAsk $a, string $is, Country $country, bool $reads = false): array
    {
        $row = $this->row($a, $country, new Collection);

        // An address that was typed can be a home. It is read only on the page of a running trip. Everywhere else stands the area.
        if (! $reads) {
            foreach (['from' => $a->from_place, 'to' => $a->to_place] as $k => $p) {
                ($p['typed'] ?? true) && $row[$k] = ['name' => $p['name'], 'address' => null, 'point' => null];
            }
        }

        return [...$row, 'is' => $is, 'created' => $a->created_at->toIso8601String(), ...($is === 'taken' || $is === 'ended' ? [] : ['team' => null, 'come' => null])];
    }

    /**
     * @param  Collection<array-key, string>  $services
     * @return array<string, mixed>
     */
    private function row(AmbulanceAsk $a, Country $country, Collection $services): array
    {
        $place = fn (array $p): array => ['name' => $p['name'], 'address' => $p['address'], 'point' => $p['lat'] === null ? null : ['lat' => $p['lat'], 'long' => $p['long']]];

        return [
            'id' => $a->id, 'number' => $a->number, 'state' => $a->state, 'from' => $place($a->from_place), 'to' => $place($a->to_place), 'level' => $a->level, 'can' => $a->can, 'for' => $a->for_at === null ? null : $this->time($a->for_at, $country), 'at' => $this->time($a->created_at, $country), 'minutes' => (int) $a->created_at->diffInMinutes(now()),
            'service' => $a->service_id === null ? null : $services->get($a->service_id), 'team' => $a->team_name, 'come' => $a->come_at === null || ! in_array($a->state, ['taken', 'way'], true) ? null : ['at' => $this->time($a->come_at, $country), 'minutes' => (int) round(now()->diffInMinutes($a->come_at))],
            'ended' => $a->ended_at === null ? null : $this->time($a->ended_at, $country), 'why' => $a->ended_why === null ? null : $this->rules->off[$a->ended_why],
        ];
    }

    /** @return array<string, mixed> */
    private function step(AmbulanceStep $s, Country $country, ?string $service): array
    {
        return ['id' => $s->id, 'kind' => $s->kind, 'side' => $s->side, 'by' => $s->by, 'service' => $service, 'words' => $s->words, 'at' => $this->time($s->created_at, $country)];
    }

    /** @return list<array<string, mixed>> */
    private function places(): array
    {
        return array_values(AmbulancePlace::query()->whereNull('off_at')->orderBy('created_at')->orderBy('id')->get()->map(fn (AmbulancePlace $p): array => ['id' => $p->id, 'name' => $p->name, 'address' => $p->address, 'lat' => $p->lat, 'long' => $p->long])->all());
    }

    /**
     * The middle of how long each part takes, in minutes.
     *
     * @param  Collection<int, AmbulanceAsk>  $asks
     * @return list<array{name: string, value: int}>
     */
    private function parts(Collection $asks): array
    {
        // A trip for another day would make "until the door" look slow.
        $steps = AmbulanceStep::query()->whereIn('ask_id', $asks->whereNull('for_at')->pluck('id'))->orderBy('id')->get(['id', 'centre_id', 'ask_id', 'kind', 'created_at'])->groupBy('ask_id')->map(fn (Collection $of): Collection => $of->pluck('created_at', 'kind'));
        $out = [];
        $keys = [...array_keys(self::DONE), 'handed'];

        foreach (array_values(self::DONE) as $i => $name) {
            $all = $steps->map(fn (Collection $at): ?int => $at->has($keys[$i]) && $at->has($keys[$i + 1]) ? max(0, (int) $at[$keys[$i]]->diffInMinutes($at[$keys[$i + 1]])) : null)->filter(fn (?int $m): bool => $m !== null);
            $all->isEmpty() || $out[] = ['name' => $name, 'value' => (int) round((float) $all->median())];
        }

        return $out;
    }

    /**
     * @param  Collection<array-key, mixed>  $asks
     * @return Collection<array-key, Collection<int, \stdClass>>
     */
    private function sends(Collection $asks): Collection
    {
        return DB::table('ambulance_sends')->whereIn('ask_id', $asks)->orderBy('id')->get()->groupBy('ask_id');
    }

    /**
     * @param  Collection<int, \stdClass>  $sends
     * @return array{all: int, no: int}
     */
    private function counts(Collection $sends): array
    {
        return ['all' => $sends->count(), 'no' => $sends->where('state', 'no')->count()];
    }

    /**
     * @param  Collection<array-key, mixed>  $ids
     * @return Collection<array-key, string>
     */
    private function names(Collection $ids): Collection
    {
        return AmbulanceService::query()->whereIn('id', $ids->filter()->unique())->toBase()->pluck('name', 'id');
    }

    private function time(Carbon $at, Country $country): string
    {
        return $at->copy()->setTimezone($country->timezone)->format('Y-m-d H:i');
    }
}
