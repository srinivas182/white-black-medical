<?php

declare(strict_types=1);

namespace App\Wards;

use App\Access\Ability;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\HospitalDay\DayDesk;
use App\HospitalDay\DayPages;
use App\HospitalDay\RoundQuestion;
use App\Lab\LabBook;
use App\Lab\LabTest;
use App\Lab\LabWork;
use App\Notes\Note;
use App\Specialists\SpecialistBook;
use App\Updates\Updates;
use App\WardEase\NextPerson;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** The round of today: who was seen, what is new, what the ward has to do, and who called. "Seen" means that a doctor signed a note about today. */
final readonly class RoundPages
{
    public function __construct(private RoundDesk $desk, private CallDesk $calls, private WardGate $gate, private WardRules $rules, private SpecialistBook $people, private Updates $updates, private PaperPages $papers) {}

    /** For the menu: calls that wait for this doctor. */
    public function waiting(Centre $centre, StaffMember $me): int
    {
        return $me->may(Ability::RoundWards) && $this->desk->on($centre) ? WardCall::query()->where(['doctor_id' => $me->id, 'state' => 'open'])->count() : 0;
    }

    /** @return array<string, mixed> */
    public function board(Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $today = $country->today();
        $names = $this->names();
        $rows = $this->rows($centre, $me, $country, $names);
        $calls = $this->open($centre, $me, $country, $names);
        $from = $today->copy()->subDays(13);
        $past = WardCall::query()->where('created_at', '>=', $from)->get(['id', 'created_at', 'answered_at']);
        $took = $past->whereNotNull('answered_at')->map(fn (WardCall $c): int => (int) $c->created_at->diffInMinutes($c->answered_at))->sort()->values();
        $rule = CallDesk::rule();

        return [
            'today' => $today->toDateString(), 'at' => now()->setTimezone($country->timezone)->format('H:i'), 'me' => $me->id, 'rows' => $rows['here'], 'elsewhere' => $rows['elsewhere'], 'calls' => $calls,
            'middle' => $took->isEmpty() ? null : $took[intdiv($took->count() - 1, 2)], 'answered' => $took->count(), 'chart' => $this->days($country, $from),
            'rule' => $rule === null ? null : ['minutes' => $rule->minutes, 'name' => $rule->next_name, 'phone' => $rule->next_phone, 'words' => $rule->words, 'by' => (string) $names->get($rule->made_by), 'at' => $this->time($rule->created_at, $country)],
            'doctors' => $this->doctors(null), 'toSign' => $me->may(Ability::RoundWards) ? WardSet::query()->whereNull('off_at')->whereNull('signed_at')->where('made_by', '<>', $me->id)->count() : 0,
            'can' => ['round' => $me->may(Ability::RoundWards), 'sets' => $me->may(Ability::WriteSets), 'rule' => $me->may(Ability::SetCallRules), 'setup' => $me->may(Ability::SetUpWards)],
        ];
    }

    /** @return array<string, mixed> One patient on the round */
    public function stay(string $id, Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $s = Stay::query()->with(['patient' => fn ($q) => $q->withoutGlobalScope('real')])->findOrFail($id);
        $this->people->read('round', $s->patient, $me);
        $names = $this->names();
        $tasks = WardTask::query()->where('stay_id', $s->id)->orderByRaw('done_at is not null or off_at is not null')->orderByDesc('created_at')->orderBy('place')->limit(200)->get();
        $sets = WardSet::query()->whereIn('id', WardOrder::query()->whereKey($tasks->pluck('order_id')->unique())->whereNotNull('set_id')->select('set_id'))->pluck('name', 'id');
        $orders = WardOrder::query()->whereKey($tasks->pluck('order_id')->unique())->get()->keyBy('id');
        $calls = WardCall::query()->where('stay_id', $s->id)->orderByDesc('created_at')->orderBy('id')->limit(50)->get();
        $rounds = $me->may(Ability::RoundWards);
        $all = $this->rows($centre, $me, $country, $names)['here'];
        $row = collect($all)->firstWhere('id', $s->id);
        $next = self::after($s->id, $all);

        return [
            'id' => $s->id, 'number' => $s->number, 'open' => in_array($s->state, ['asked', 'in'], true), 'patient' => $this->people->who($s->patient), 'place' => $row['place'] ?? null, 'days' => $row['days'] ?? null, 'why' => $me->may(Ability::ReadStays) ? $s->why : null,
            'ready' => $s->ready_at !== null, 'seen' => $row['seen'] ?? null, 'last' => $row['last'] ?? null, 'fresh' => $row['fresh'] ?? 0, 'today' => $country->today()->toDateString(), 'me' => $me->id,
            'tasks' => array_values($tasks->map(fn (WardTask $t): array => [
                'id' => $t->id, 'words' => $t->words, 'due' => $t->due, 'kind' => $t->kind, 'hour' => $t->due_at === null ? null : $this->time($t->due_at, $country), 'by' => (string) $names->get((string) $orders->get($t->order_id)?->made_by), 'at' => $this->time($t->created_at, $country), 'set' => $sets->get((string) $orders->get($t->order_id)?->set_id),
                'end' => ($end = $t->done_at ?? $t->off_at) === null ? null : ['done' => $t->done_at !== null, 'by' => (string) $names->get((string) ($t->done_by ?? $t->off_by)), 'at' => $this->time($end, $country), 'words' => $t->end_words],
            ])->all()),
            // What the patient asked for this round. Null: not here.
            'questions' => app(DayDesk::class)->on($centre) ? app(DayPages::class)->questions($s->id, $country) : null,
            // Stays readable when the switch is off again.
            'paper' => $this->papers->ofStay($s->id, $country),
            'calls' => $this->shown($calls, $country, $names, $me), 'doctors' => $this->doctors(NewsReport::ward($s)), 'sets' => $rounds ? $this->sets(true)['sets'] : [], 'tests' => $rounds && $me->may(Ability::OrderTests) && $this->updates->has(LabBook::UPDATE, $centre),
            'next' => $next, 'can' => ['round' => $rounds, 'story' => $me->may(Ability::ReadNotes), 'write' => $me->may(Ability::WriteNotes), 'ready' => $me->may(Ability::AskStay)],
        ];
    }

    /** @return ?array{id: string, name: string, place: ?string, left: int} Who comes next after this one. Null: everybody was seen, or this one not yet */
    public function next(string $stay, Centre $centre, StaffMember $me): ?array
    {
        $all = $this->rows($centre, $me, Country::of($centre->country), $this->names())['here'];

        return (collect($all)->firstWhere('id', $stay)['seen'] ?? null) === null ? null : self::after($stay, $all);
    }

    /**
     * Nobody has seen this person today.
     *
     * @param  list<array<string, mixed>>  $all
     * @return ?array{id: string, name: string, place: ?string, left: int}
     */
    private static function after(string $stay, array $all): ?array
    {
        $walk = array_map(fn (array $r): array => ['id' => (string) $r['id'], 'name' => (string) $r['name'], 'place' => $r['place'] === null ? null : (string) $r['place']], $all);

        return NextPerson::after($stay, $walk, array_combine(array_column($walk, 'id'), array_map(fn (array $r): bool => $r['seen'] === null, $all)));
    }

    /**
     * @param  bool  $signed  Only what can be used now
     * @return array{sets: list<array<string, mixed>>}
     */
    public function sets(bool $signed): array
    {
        $names = $this->names();
        $sets = WardSet::query()->whereNull('off_at')->when($signed, fn ($q) => $q->whereNotNull('signed_at'))->orderBy('name')->orderBy('created_at')->orderBy('id')->get();
        $tests = LabTest::query()->with('lab')->whereKey($sets->flatMap(fn (WardSet $s): array => array_filter(array_column($s->lines, 'test')))->unique()->values()->all())->get()->keyBy('id');
        $used = WardOrder::query()->whereIn('set_id', $sets->modelKeys())->get(['id', 'set_id'])->countBy('set_id');

        return ['sets' => array_values($sets->map(fn (WardSet $s): array => [
            'id' => $s->id, 'name' => $s->name, 'replaces' => $s->replaces_id, 'by' => (string) $names->get($s->made_by), 'byId' => $s->made_by, 'at' => $s->created_at->toDateString(), 'signed' => $s->signed_at === null ? null : ['by' => (string) $names->get((string) $s->signed_by), 'at' => $s->signed_at->toDateString()], 'used' => (int) ($used[$s->id] ?? 0),
            'lines' => array_map(function (array $l) use ($tests): array {
                $test = $l['test'] === null ? null : $tests->get($l['test']);

                // A test that left the list, or got a rule of its own, cannot be ticked any more.
                return [...$l, 'words' => $test->name ?? $l['words'], 'gone' => $l['kind'] === 'test' && ($test === null || ! $test->active || ! $test->lab->active || $test->careful), 'outside' => $test !== null && ! $test->lab->own];
            }, $s->lines),
        ])->all())];
    }

    /** @return array<string, mixed> */
    public function setsPage(Centre $centre, StaffMember $me): array
    {
        return [...$this->sets(false), 'me' => $me->id, 'most' => $this->rules->mostLines, 'can' => ['write' => $me->may(Ability::WriteSets), 'sign' => $me->may(Ability::RoundWards)],
            'tests' => $this->updates->has(LabBook::UPDATE, $centre) ? array_values(LabTest::query()->with('lab')->where(['active' => true, 'careful' => false])->orderBy('name')->orderBy('id')->get()->filter(fn (LabTest $t): bool => $t->lab->active)->map(fn (LabTest $t): array => ['id' => $t->id, 'name' => $t->name, 'lab' => $t->lab->name])->all()) : []];
    }

    /**
     * @param  Collection<array-key, string>  $names
     * @return array{here: list<array<string, mixed>>, elsewhere: int}
     */
    private function rows(Centre $centre, StaffMember $me, Country $country, Collection $names): array
    {
        $today = $country->today();
        $stays = Stay::query()->with(['patient' => fn ($q) => $q->withoutGlobalScope('real')])->where('state', 'in')->orderBy('in_at')->orderBy('id')->get();
        $times = BedTime::query()->whereNull('until_at')->whereIn('stay_id', $stays->modelKeys())->pluck('bed_id', 'stay_id');
        $beds = Bed::query()->whereKey($times->values())->get()->keyBy('id');
        $wards = Ward::query()->pluck('name', 'id');
        $doctors = RoundDesk::doctors()->pluck('id')->all();
        $notes = Note::query()->whereIn('patient_id', $stays->pluck('patient_id'))->whereIn('written_by', $doctors)->orderBy('created_at')->orderBy('id')->get(['id', 'patient_id', 'written_by', 'about_day', 'created_at'])->keyBy('patient_id');
        $tasks = WardTask::query()->whereIn('stay_id', $stays->modelKeys())->whereNull('done_at')->whereNull('off_at')->get(['id', 'stay_id', 'due'])->groupBy('stay_id');
        $calls = WardCall::query()->whereIn('stay_id', $stays->modelKeys())->whereIn('state', ['open', 'coming'])->get(['id', 'stay_id', 'state', 'limit_at'])->groupBy('stay_id');
        $asks = app(DayDesk::class)->on($centre) ? RoundQuestion::query()->whereIn('stay_id', $stays->modelKeys())->whereNull('answered_at')->whereNull('off_at')->get(['id', 'stay_id'])->countBy('stay_id') : new Collection;
        $out = $me->may(Ability::OrderTests) && $this->updates->has(LabBook::UPDATE, $centre) ? LabWork::query()->whereIn('patient_id', $stays->pluck('patient_id'))->whereNotNull('released_id')->where('released_at', '>=', now()->subDays(30))->get(['id', 'patient_id', 'released_at']) : new Collection;
        $here = [];
        $elsewhere = 0;

        foreach ($stays as $s) {
            $bed = $beds->get((string) $times->get($s->id));
            $ward = $bed->ward_id ?? $s->ward_id;

            if (! $this->gate->shows($centre, $me, $ward)) {
                $elsewhere++;

                continue;
            }

            $last = $notes->get($s->patient_id);
            $of = $calls->get($s->id) ?? new Collection;
            $since = $last === null || $last->created_at < $s->in_at ? $s->in_at : $last->created_at;
            $here[] = [
                'id' => $s->id, 'patient' => $s->patient_id, 'name' => $s->patient->name(), 'ward' => $ward === null ? '' : (string) $wards->get($ward), 'place' => $bed === null ? null : "{$wards->get($bed->ward_id)}, bed {$bed->name}", 'days' => (int) ($s->in_at ?? now())->diffInDays(now()), 'ready' => $s->ready_at !== null,
                'seen' => $last !== null && $last->about_day === $today->toDateString() ? ['by' => (string) $names->get($last->written_by), 'at' => $last->created_at->copy()->setTimezone($country->timezone)->format('H:i')] : null, 'last' => $last?->about_day,
                'fresh' => $out->filter(fn (LabWork $w): bool => $w->patient_id === $s->patient_id && $w->released_at > $since)->count(), 'tasks' => ($tasks->get($s->id) ?? new Collection)->count(), 'asks' => (int) ($asks[$s->id] ?? 0),
                'call' => match (true) {
                    $of->contains(fn (WardCall $c): bool => $c->state === 'open' && $c->limit_at !== null && $c->limit_at->isPast()) => 'late', $of->contains('state', 'open') => 'open', $of->isNotEmpty() => 'coming', default => null
                },
            ];
        }

        // Who needs somebody comes first, then who was not seen, then by bed.
        $rank = ['late' => 0, 'open' => 1, 'coming' => 2];
        usort($here, fn (array $a, array $b): int => [$rank[$a['call'] ?? ''] ?? 3, $a['seen'] !== null] <=> [$rank[$b['call'] ?? ''] ?? 3, $b['seen'] !== null] ?: strnatcmp((string) $a['place'], (string) $b['place']) ?: strcmp($a['id'], $b['id']));

        return ['here' => $here, 'elsewhere' => $elsewhere];
    }

    /**
     * @param  Collection<array-key, string>  $names
     * @return list<array<string, mixed>> What is open, and what ended in the last 12 hours
     */
    private function open(Centre $centre, StaffMember $me, Country $country, Collection $names): array
    {
        $calls = WardCall::query()->where(fn ($q) => $q->whereIn('state', ['open', 'coming'])->orWhere('created_at', '>', now()->subHours(12)))->orderByRaw("state <> 'open'")->orderByRaw("state <> 'coming'")->orderByRaw('limit_at asc nulls last')->orderByDesc('created_at')->orderBy('id')->limit(100)->get();

        return $this->shown($calls->filter(fn (WardCall $c): bool => $this->calls->sees($c, $centre, $me))->values(), $country, $names, $me);
    }

    /**
     * @param  Collection<int, WardCall>  $calls
     * @param  Collection<array-key, string>  $names
     * @return list<array<string, mixed>>
     */
    private function shown(Collection $calls, Country $country, Collection $names, StaffMember $me): array
    {
        $lines = WardCallLine::query()->whereIn('call_id', $calls->pluck('id'))->orderBy('id')->get()->toBase()->groupBy('call_id');
        $stays = Stay::query()->with(['patient' => fn ($q) => $q->withoutGlobalScope('real')])->whereKey($calls->pluck('stay_id')->unique())->get()->keyBy('id');
        $beds = BedTime::query()->whereNull('until_at')->whereIn('stay_id', $stays->keys())->pluck('bed_id', 'stay_id');
        $places = Bed::query()->whereKey($beds->values())->get()->mapWithKeys(fn (Bed $b): array => [$b->id => Ward::query()->whereKey($b->ward_id)->value('name').", bed {$b->name}"]);

        return array_values($calls->map(fn (WardCall $c): array => [
            'id' => $c->id, 'stay' => $c->stay_id, 'patient' => $c->patient_id, 'name' => $stays[$c->stay_id]->patient->name(), 'place' => $places->get((string) $beds->get($c->stay_id)), 'urgency' => $c->urgency, 'what' => $c->what, 'now' => $c->now, 'ask' => $c->ask,
            'by' => (string) $names->get($c->made_by), 'at' => $this->time($c->created_at, $country), 'minutes' => (int) $c->created_at->diffInMinutes($c->answered_at ?? now()), 'left' => $c->state === 'open' && $c->limit_at !== null ? (int) floor(now()->diffInMinutes($c->limit_at)) : null,
            'state' => $c->state, 'doctor' => ['id' => $c->doctor_id, 'name' => (string) $names->get($c->doctor_id)], 'mine' => $c->doctor_id === $me->id,
            'lines' => array_values(($lines->get($c->id) ?? new Collection)->map(fn (WardCallLine $l): array => ['kind' => $l->kind, 'words' => $l->words, 'by' => $l->made_by === null ? null : (string) $names->get($l->made_by), 'to' => $l->to_id === null ? null : (string) $names->get($l->to_id), 'at' => $this->time($l->created_at, $country)])->all()),
        ])->all());
    }

    /** @return list<array{id: string, name: string, here: bool}> Who works on this ward now comes first */
    public function doctors(?string $ward): array
    {
        $on = WardDuty::query()->whereNull('off_at')->where('from_at', '<=', now())->where('until_at', '>', now())->when($ward !== null, fn ($q) => $q->where('ward_id', $ward))->pluck('staff_member_id')->all();

        return array_values(RoundDesk::doctors()->map(fn (StaffMember $m): array => ['id' => $m->id, 'name' => $m->name, 'here' => in_array($m->id, $on, true)])->sortBy([fn (array $a, array $b): int => [$b['here'], $a['name']] <=> [$a['here'], $b['name']]])->all());
    }

    /**
     * @return array{labels: list<string>, there: list<int>, seen: list<int>}
     */
    private function days(Country $country, Carbon $from): array
    {
        $days = array_map(fn (int $n): Carbon => $from->copy()->addDays($n), range(0, 13));
        $stays = Stay::query()->whereNotNull('in_at')->where(fn ($q) => $q->whereNull('ended_at')->orWhere('ended_at', '>=', $from))->get(['id', 'patient_id', 'in_at', 'ended_at']);
        $notes = Note::query()->whereIn('patient_id', $stays->pluck('patient_id')->unique())->whereIn('written_by', RoundDesk::doctors()->pluck('id'))->where('about_day', '>=', $from->toDateString())->get(['id', 'patient_id', 'about_day'])->mapToGroups(fn (Note $n): array => [$n->about_day => $n->patient_id]);
        // Whoever came and went on the same day counts too.
        $there = array_map(fn (Carbon $d): Collection => $stays->filter(fn (Stay $s): bool => $s->in_at < $d->copy()->addDay() && ($s->ended_at === null || $s->ended_at >= $d))->pluck('patient_id')->unique(), $days);

        return [
            'labels' => array_map(fn (Carbon $d): string => $d->format('j M'), $days), 'there' => array_map(fn (Collection $p): int => $p->count(), $there),
            'seen' => array_map(fn (Collection $p, Carbon $d): int => $p->intersect($notes->get($d->toDateString()) ?? [])->count(), $there, $days),
        ];
    }

    /** @return Collection<array-key, string> */
    private function names(): Collection
    {
        return StaffMember::query()->pluck('name', 'id')->toBase();
    }

    private function time(Carbon $at, Country $country): string
    {
        return $at->copy()->setTimezone($country->timezone)->format('Y-m-d H:i');
    }
}
