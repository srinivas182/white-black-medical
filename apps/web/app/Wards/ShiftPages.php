<?php

declare(strict_types=1);

namespace App\Wards;

use App\Access\Ability;
use App\Care\CareBook;
use App\Care\VitalSigns;
use App\Care\WarningLevels;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Specialists\SpecialistBook;
use App\WardEase\NextPerson;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** What a ward nurse reads: the list of the shift, the chart of one person, and the scores of the hospital. */
final readonly class ShiftPages
{
    public function __construct(private ShiftDesk $desk, private ScoreDesk $scores, private WardGate $gate, private WardRules $rules, private SpecialistBook $people, private RoundPages $rounds) {}

    /** For the menu: what is late for the people that somebody looks after. */
    public function waiting(Centre $centre, StaffMember $me): int
    {
        if (! $me->may(Ability::NurseWards) || ! $this->desk->on($centre)) {
            return 0;
        }

        $late = WardTask::query()->whereNull('done_at')->whereNull('off_at')->where('due_at', '<', now()->subMinutes($this->rules->nurse['graceMinutes']))->whereIn('stay_id', Stay::query()->where('state', 'in')->select('id'))->get(['id', 'stay_id'])->countBy('stay_id');
        $cares = $this->cares($late->keys()->all());

        return (int) $late->filter(fn (int $n, string $stay): bool => ShiftDesk::keeper(array_values($cares->get($stay)?->all() ?? [])) === $me->id)->sum();
    }

    /** @return array<string, mixed> */
    public function board(Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $names = $this->names();
        ['stays' => $stays, 'elsewhere' => $elsewhere] = $this->here($centre, $me);
        $ids = $stays->pluck('stay.id')->all();
        $tasks = WardTask::query()->whereIn('stay_id', $ids)->whereNull('done_at')->whereNull('off_at')->orderByRaw('due_at asc nulls last')->orderBy('created_at')->orderBy('place')->orderBy('id')->get();
        $makers = WardOrder::query()->whereIn('id', $tasks->pluck('order_id')->unique())->pluck('made_by', 'id');
        $moves = WardTaskMove::query()->whereIn('task_id', $tasks->modelKeys())->orderBy('created_at')->orderBy('id')->get()->keyBy('task_id');
        $cares = $this->cares($ids);
        $scores = $this->last($stays->pluck('stay')->all(), $country);
        $ended = WardTask::query()->whereIn('stay_id', $ids)->where('done_at', '>', now()->subHours($this->rules->nurse['shiftHours']))->get(['id', 'due_at', 'done_at']);

        return [
            'at' => now()->setTimezone($country->timezone)->format('H:i'), 'now' => now()->setTimezone($country->timezone)->format('Y-m-d\TH:i'), 'me' => $me->id, 'elsewhere' => $elsewhere,
            'people' => array_values($stays->map(fn (array $s): array => [
                'id' => $s['stay']->id, 'name' => $s['stay']->patient->name(), 'place' => $s['place'], 'ward' => $s['ward'], ...$this->careOf($cares->get($s['stay']->id)?->all() ?? [], $names, $country), 'score' => $scores[$s['stay']->id],
            ])->all()),
            'tasks' => array_values($tasks->map(fn (WardTask $t): array => ['stay' => $t->stay_id, ...$this->task($t, (string) $names->get((string) $makers->get($t->order_id)), $moves->get($t->id), $names, $country)])->all()),
            'done' => $ended->count(), 'chart' => $this->hours($ended, $country), 'team' => $this->team($me), 'rules' => ScoreDesk::signed()->isNotEmpty(),
            'can' => ['round' => $me->may(Ability::RoundWards), 'scores' => $me->may(Ability::WriteScores) || $me->may(Ability::RoundWards)],
        ];
    }

    /**
     * Whom to measure next, on the walk from this bed.
     *
     * @return ?array{id: string, name: string, place: ?string, left: int, at: string, minutes: int}
     */
    public function next(string $here, Centre $centre, StaffMember $me): ?array
    {
        $walk = $this->walk($centre, $me);
        $due = WardTask::query()->whereIn('stay_id', array_column($walk, 'id'))->where('kind', 'measure')->whereNull('done_at')->whereNull('off_at')->where('due_at', '<=', now()->addMinutes($this->rules->nurse['soonMinutes']))->orderBy('due_at')->get(['id', 'stay_id', 'due_at'])->unique('stay_id')->keyBy('stay_id');
        $next = NextPerson::after($here, $walk, $due->map(fn (): bool => true)->all());
        $at = $next === null ? null : $due[$next['id']]->due_at;

        return $next === null || $at === null ? null : [...$next, 'at' => $this->time($at, Country::of($centre->country)), 'minutes' => (int) floor(now()->diffInMinutes($at))];
    }

    /** @return list<array{id: string, name: string, place: ?string}> My people in the order of the beds */
    public function walk(Centre $centre, StaffMember $me): array
    {
        $walk = array_values($this->here($centre, $me)['stays']->map(fn (array $s): array => ['id' => $s['stay']->id, 'name' => $s['stay']->patient->name(), 'place' => $s['place']])->all());
        $cares = $this->cares(array_column($walk, 'id'));

        return NextPerson::mine($walk, $cares->map(fn (Collection $c): ?string => ShiftDesk::keeper(array_values($c->all())))->all(), $me->id);
    }

    /** @return array<string, mixed> Everything that was measured in this stay, the score, and what is to do */
    public function chart(string $id, Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $names = $this->names();
        $stay = Stay::query()->with(['patient' => fn ($q) => $q->withoutGlobalScope('real')])->findOrFail($id);
        $this->people->read('shift', $stay->patient, $me);
        $who = $this->people->who($stay->patient);
        $from = ($stay->in_at ?? $stay->asked_at)->copy()->subHours(6);
        $sets = VitalSigns::query()->with('person')->whereIn('patient_id', CareBook::files($stay->patient))->where('taken_at', '>=', $from)->orderByDesc('taken_at')->orderByDesc('created_at')->orderByDesc('id')->limit(200)->get();
        $old = $sets->whereNotNull('corrects_id')->keyBy('corrects_id');
        $scores = WardScore::query()->where('stay_id', $stay->id)->whereIn('vitals_id', $sets->modelKeys())->get()->keyBy('vitals_id');
        $rules = WardScoreRule::query()->whereIn('id', $scores->pluck('rule_id')->unique())->get()->keyBy('id');
        $last = $sets->first(fn (VitalSigns $v): bool => ! $old->has($v->id) && $v->values !== []);
        $rule = $this->scores->of($stay->patient, $last->values ?? []);
        $tasks = WardTask::query()->where('stay_id', $stay->id)->orderByRaw('done_at is not null or off_at is not null')->orderByRaw('case when done_at is null and off_at is null then due_at end asc nulls last')->orderByRaw('coalesce(done_at, off_at) desc')->orderBy('place')->orderBy('id')->limit(120)->get();
        $makers = WardOrder::query()->whereIn('id', $tasks->pluck('order_id')->unique())->pluck('made_by', 'id');
        $moves = WardTaskMove::query()->whereIn('task_id', $tasks->modelKeys())->orderBy('created_at')->orderBy('id')->get()->keyBy('task_id');
        $lines = ShiftDesk::lines($stay->id);
        $place = $this->here($centre, $me)['stays']->first(fn (array $s): bool => $s['stay']->id === $stay->id);

        return [
            'id' => $stay->id, 'open' => $stay->state === 'in', 'patient' => $who, 'place' => $place['place'] ?? null, 'me' => $me->id, 'now' => now()->setTimezone($country->timezone)->format('Y-m-d\TH:i'),
            'asksPregnancy' => WarningLevels::asksPregnancy((int) Carbon::parse($stay->patient->birth_date)->age, $stay->patient->sex),
            'rule' => $rule instanceof WardScoreRule ? ['id' => $rule->id, 'name' => $rule->name, 'source' => $rule->source, 'needs' => array_keys($rule->parts), 'signed' => (string) $names->get((string) $rule->signed_by), 'as' => $rule->signed_as, 'day' => $rule->signed_at?->copy()->setTimezone($country->timezone)->toDateString()] : null,
            'silent' => $rule instanceof WardScoreRule ? null : $rule, 'missing' => $rule instanceof WardScoreRule && $last !== null ? ScoreDesk::missing($rule, $last->values) : [],
            'score' => $this->last([$stay], $country)[$stay->id],
            'sets' => array_values($sets->map(fn (VitalSigns $v): array => [
                'id' => $v->id, 'at' => $this->time($v->taken_at, $country), 'by' => $v->person->name, 'values' => (object) $v->values, 'note' => $v->note, 'why' => $v->why, 'corrects' => $v->corrects_id, 'old' => $old->has($v->id), 'gone' => $v->values === [],
                'points' => (object) array_filter($scores->get($v->id)->result['points'] ?? []), 'total' => $scores->get($v->id)->result['total'] ?? null, 'rule' => ($s = $scores->get($v->id)) === null ? null : $rules->get($s->rule_id)?->name,
            ])->all()),
            'tasks' => array_values($tasks->map(fn (WardTask $t): array => [...$this->task($t, (string) $names->get((string) $makers->get($t->order_id)), $moves->get($t->id), $names, $country), 'mine' => $makers->get($t->order_id) === $me->id,
                'end' => ($end = $t->done_at ?? $t->off_at) === null ? null : ['done' => $t->done_at !== null, 'by' => (string) $names->get((string) ($t->done_by ?? $t->off_by)), 'at' => $this->time($end, $country), 'words' => $t->end_words]])->all()),
            ...$this->careOf($lines, $names, $country),
            'handed' => array_map(fn (WardCare $l): array => ['kind' => $l->kind, 'by' => (string) $names->get($l->nurse_id), 'to' => $l->to_id === null ? null : (string) $names->get($l->to_id), 'words' => $l->words, 'at' => $this->time($l->created_at, $country)], $lines),
            'doctors' => $this->rounds->doctors($place['wardId'] ?? null), 'team' => $this->team($me), 'can' => ['round' => $me->may(Ability::RoundWards), 'story' => $me->may(Ability::ReadNotes)],
        ];
    }

    /** @return array<string, mixed> */
    public function scoresPage(Centre $centre, StaffMember $me): array
    {
        $names = $this->names();
        $country = Country::of($centre->country);
        $used = WardScore::query()->where('created_at', '>', now()->subDays(7))->get(['id', 'rule_id'])->countBy('rule_id');
        $day = fn (?Carbon $at): ?string => $at?->copy()->setTimezone($country->timezone)->toDateString();

        return [
            'me' => $me->id, 'can' => ['write' => $me->may(Ability::WriteScores), 'sign' => $me->may(Ability::RoundWards)],
            'rules' => array_values(WardScoreRule::query()->whereNull('off_at')->orderBy('from_age')->orderBy('created_at')->orderBy('id')->get()->map(fn (WardScoreRule $r): array => [
                'id' => $r->id, 'name' => $r->name, 'source' => $r->source, 'from' => $r->from_age, 'to' => $r->to_age, 'pregnant' => $r->pregnant, 'parts' => (object) $r->parts, 'steps' => $r->steps, 'replaces' => $r->replaces_id, 'by' => (string) $names->get($r->made_by), 'byId' => $r->made_by, 'at' => $day($r->created_at),
                'signed' => $r->signed_at === null ? null : ['by' => (string) $names->get((string) $r->signed_by), 'as' => $r->signed_as, 'at' => $day($r->signed_at)], 'used' => (int) ($used[$r->id] ?? 0),
            ])->all()),
        ];
    }

    /**
     * The newest score of each stay, and how it was before.
     *
     * @param  array<array-key, Stay>  $stays
     * @return array<string, ?array{total: int, before: ?int, at: string, minutes: int, again: int, call: string, words: string, one: bool, rule: string, high: bool, called: bool}>
     */
    public function last(array $stays, Country $country): array
    {
        $ids = array_map(fn (Stay $s): string => $s->id, array_values($stays));
        $all = WardScore::query()->whereIn('stay_id', $ids)->where('created_at', '>', now()->subDays(3))->get();
        $sets = VitalSigns::query()->whereIn('id', $all->pluck('vitals_id'))->get(['id', 'taken_at', 'created_at'])->keyBy('id');
        $old = VitalSigns::query()->whereIn('corrects_id', $sets->keys())->pluck('corrects_id')->flip();
        $rules = WardScoreRule::query()->whereIn('id', $all->pluck('rule_id')->unique())->get()->keyBy('id');
        $calls = WardCall::query()->whereIn('stay_id', $ids)->where('created_at', '>', now()->subDays(3))->orderByDesc('created_at')->get(['id', 'stay_id', 'created_at'])->unique('stay_id')->keyBy('stay_id');
        $of = $all->reject(fn (WardScore $s): bool => $old->has($s->vitals_id))->sortByDesc(fn (WardScore $s): string => $sets[$s->vitals_id]->taken_at->format('Y-m-d H:i:s.u').$sets[$s->vitals_id]->created_at->format('Y-m-d H:i:s.u'))->groupBy('stay_id');
        $out = [];

        foreach ($ids as $id) {
            $mine = $of->get($id)?->values();
            $s = $mine?->first();

            if ($s === null) {
                $out[$id] = null;

                continue;
            }

            $rule = $rules[$s->rule_id];
            $step = $rule->steps[$s->result['step']] ?? ['from' => 0, 'one' => null, 'again' => 0, 'call' => '', 'words' => ''];
            $at = $sets[$s->vitals_id]->taken_at;
            $out[$id] = ['total' => $s->result['total'], 'before' => $mine->get(1)?->result['total'], 'at' => $this->time($at, $country), 'minutes' => (int) $at->diffInMinutes(now()), 'again' => $step['again'], 'call' => $step['call'], 'words' => $step['words'], 'one' => $s->result['total'] < $step['from'], 'rule' => $rule->name,
                'high' => $step['call'] !== '', 'called' => ($c = $calls->get($id)) !== null && $c->created_at->gte($at)];
        }

        return $out;
    }

    /** @return array{stays: Collection<int, array{stay: Stay, place: ?string, ward: string, wardId: ?string}>, elsewhere: int} */
    public function here(Centre $centre, StaffMember $me, bool $all = false): array
    {
        $stays = Stay::query()->with(['patient' => fn ($q) => $q->withoutGlobalScope('real')])->where('state', 'in')->orderBy('in_at')->orderBy('id')->get();
        $times = BedTime::query()->whereNull('until_at')->whereIn('stay_id', $stays->modelKeys())->pluck('bed_id', 'stay_id');
        $beds = Bed::query()->whereIn('id', $times->values())->get()->keyBy('id');
        $wards = Ward::query()->pluck('name', 'id');
        $rows = $stays->toBase()->map(function (Stay $s) use ($beds, $times, $wards): array {
            $bed = $beds->get((string) $times->get($s->id));
            $ward = $bed->ward_id ?? $s->ward_id;

            return ['stay' => $s, 'place' => $bed === null ? null : "{$wards->get($bed->ward_id)}, bed {$bed->name}", 'ward' => $ward === null ? '' : (string) $wards->get($ward), 'wardId' => $ward];
        });
        $seen = $rows->filter(fn (array $s): bool => $all || $this->gate->shows($centre, $me, $s['wardId']));

        return ['stays' => $seen->sort(fn (array $a, array $b): int => strnatcmp((string) $a['place'], (string) $b['place']) ?: strcmp($a['stay']->id, $b['stay']->id))->values(), 'elsewhere' => $rows->count() - $seen->count()];
    }

    /**
     * @param  Collection<array-key, string>  $names
     * @return array<string, mixed>
     */
    private function task(WardTask $t, string $by, ?WardTaskMove $move, Collection $names, Country $country): array
    {
        return ['id' => $t->id, 'words' => $t->words, 'kind' => $t->kind, 'due' => $t->due, 'at' => $t->due_at === null ? null : $this->time($t->due_at, $country), 'left' => $t->due_at === null ? null : (int) floor(now()->diffInMinutes($t->due_at)), 'every' => $t->every, 'by' => $by, 'planned' => $this->time($t->created_at, $country),
            'moved' => $move === null ? null : ['words' => $move->words, 'by' => (string) $names->get($move->made_by), 'at' => $this->time($move->created_at, $country)]];
    }

    /**
     * @param  array<array-key, WardCare>  $lines
     * @param  Collection<array-key, string>  $names
     * @return array{nurse: ?array{id: string, name: string}, offered: ?array{id: string, name: string, words: ?string, by: string}, told: ?array{words: string, by: string, at: string}}
     */
    private function careOf(array $lines, Collection $names, Country $country): array
    {
        $lines = array_values($lines);
        $keeper = ShiftDesk::keeper($lines);
        $first = $lines[0] ?? null;
        $told = array_find($lines, fn (WardCare $l): bool => $l->words !== null);

        return ['nurse' => $keeper === null ? null : ['id' => $keeper, 'name' => (string) $names->get($keeper)],
            'offered' => $first === null || $first->kind !== 'give' ? null : ['id' => (string) $first->to_id, 'name' => (string) $names->get((string) $first->to_id), 'words' => $first->words, 'by' => (string) $names->get($first->nurse_id)],
            'told' => $told === null || $told->created_at->lt(now()->subDay()) ? null : ['words' => (string) $told->words, 'by' => (string) $names->get($told->nurse_id), 'at' => $this->time($told->created_at, $country)]];
    }

    /**
     * @param  array<array-key, mixed>  $stays
     * @return Collection<array-key, Collection<int, WardCare>>
     */
    public function cares(array $stays): Collection
    {
        return WardCare::query()->whereIn('stay_id', $stays)->where('created_at', '>', now()->subDays(14))->orderByDesc('created_at')->orderByDesc('id')->get()->toBase()->groupBy('stay_id');
    }

    /**
     * @param  Collection<int, WardTask>  $done
     * @return array{labels: list<string>, inTime: list<int>, late: list<int>, none: list<int>}
     */
    private function hours(Collection $done, Country $country): array
    {
        $out = ['labels' => [], 'inTime' => [], 'late' => [], 'none' => []];
        $first = now()->setTimezone($country->timezone)->startOfHour()->subHours($this->rules->nurse['shiftHours'] - 1);

        for ($i = 0; $i < $this->rules->nurse['shiftHours']; $i++) {
            $from = $first->copy()->addHours($i);
            $of = $done->filter(fn (WardTask $t): bool => $t->done_at !== null && $t->done_at->gte($from) && $t->done_at->lt($from->copy()->addHour()));
            $with = $of->whereNotNull('due_at');
            $late = $with->filter(fn (WardTask $t): bool => $t->due_at !== null && $t->done_at?->gt($t->due_at->copy()->addMinutes($this->rules->nurse['graceMinutes'])) === true)->count();
            $out['labels'][] = $from->format('H:i');
            $out['inTime'][] = $with->count() - $late;
            $out['late'][] = $late;
            $out['none'][] = $of->count() - $with->count();
        }

        return $out;
    }

    /** @return list<array{id: string, name: string}> */
    private function team(StaffMember $me): array
    {
        return array_values(StaffMember::query()->where('status', 'active')->where('id', '<>', $me->id)->orderBy('id')->get()->filter(fn (StaffMember $m): bool => $m->may(Ability::NurseWards))->sortBy('name')->map(fn (StaffMember $m): array => ['id' => $m->id, 'name' => $m->name])->all());
    }

    /** @return Collection<array-key, string> */
    private function names(): Collection
    {
        return StaffMember::query()->orderBy('id')->get()->toBase()->pluck('name', 'id');
    }

    private function time(Carbon $at, Country $country): string
    {
        return $at->copy()->setTimezone($country->timezone)->format('Y-m-d H:i');
    }
}
