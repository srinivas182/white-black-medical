<?php

declare(strict_types=1);

namespace App\Checks;

use App\Access\Ability;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Inspections\InspectionFinding;
use App\Look\Looks;
use App\Quality\CheckList;
use App\Quality\CheckRound;
use App\Quality\QualityTask;
use App\Specialists\SpecialistBook;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** Walks, repairs, policies and risks in the shape that screens need, and all of it in one folder for whoever inspects. */
final readonly class ChecksReport
{
    private const int MOST = 200;

    private const int LOOSE_DAYS = 60;

    public function __construct(private ChecksRules $rules, private Marks $marks, private PolicyReport $policies, private Looks $looks) {}

    /** For the menu, on top of what Quality counts already. */
    public function waiting(Centre $centre, StaffMember $me): int
    {
        if (! $this->marks->on($centre)) {
            return 0;
        }

        $today = Country::of($centre->country)->today()->toDateString();

        return $this->policies->waiting($centre, $me) + Risk::query()->where(['state' => 'open', 'for_id' => $me->id])->where('look_on', '<=', $today)->count()
            + ($me->may(Ability::HandleSafety) ? $this->toLook($me)->count() : 0);
    }

    /** @return ?array<string, mixed> What stands on the page Quality. Null: not here */
    public function short(Centre $centre, StaffMember $me): ?array
    {
        if (! $this->marks->on($centre)) {
            return null;
        }

        $lead = $me->may(Ability::HandleSafety);
        $today = Country::of($centre->country)->today()->toDateString();
        $risks = $me->may(Ability::LookAround) ? Risk::query()->where('state', 'open')->get() : collect();

        return [
            'read' => $this->policies->waiting($centre, $me), 'loose' => $lead ? $this->loose() : [], 'risks' => $me->may(Ability::LookAround),
            'high' => $risks->filter(fn (Risk $r): bool => $this->rules->level($r->likely * $r->bad) === 'high')->count(), 'lookAgain' => $risks->where('look_on', '<=', $today)->count(),
        ];
    }

    /**
     * Said no on the last walk through a place, and nobody has a task for it. So nothing is forgotten.
     *
     * @return list<array{round: string, list: string, name: string, place: string, line: string, text: string, at: string}>
     */
    public function loose(): array
    {
        $lists = CheckList::query()->where(['active' => true, 'kind' => 'ticks'])->pluck('name', 'id');
        $rounds = CheckRound::query()->whereIn('list_id', $lists->keys()->all())->where('created_at', '>', now()->subDays(self::LOOSE_DAYS))->orderByDesc('created_at')->orderByDesc('id')->get();
        $where = fn (CheckRound $r): string => $r->list_id.'|'.mb_strtolower($r->place);
        $places = $rounds->mapWithKeys(fn (CheckRound $r): array => [$r->id => $where($r)]);
        $tasks = QualityTask::query()->whereIn('round_id', $rounds->modelKeys())->get(['id', 'centre_id', 'round_id', 'line', 'done_at', 'look']);
        $rows = [];

        foreach ($rounds->unique($where) as $r) {
            $mine = $tasks->where('round_id', $r->id);

            // Before this update a task belonged to the whole walk.
            if ($mine->contains(fn (QualityTask $t): bool => $t->line === null)) {
                continue;
            }

            $open = $tasks->filter(fn (QualityTask $t): bool => ($places[$t->round_id] ?? '') === $where($r) && ($t->round_id === $r->id || $t->done_at === null || $t->look === 'wait'))->pluck('line')->all();

            foreach ($r->answers as $a) {
                if (($a['answer'] ?? '') === 'no' && ! in_array($a['key'], $open, true)) {
                    $rows[] = ['round' => $r->id, 'list' => $r->list_id, 'name' => (string) $lists->get($r->list_id), 'place' => $r->place, 'line' => $a['key'], 'text' => $a['text'], 'at' => $r->created_at->toDateString()];
                }
            }
        }

        return array_slice($rows, 0, 30);
    }

    /**
     * Photos and words, by task or by round.
     *
     * @param  'task_id'|'round_id'  $by
     * @param  array<array-key, mixed>  $ids
     * @return Collection<array-key, list<array<string, mixed>>>
     */
    public function marksOf(string $by, array $ids): Collection
    {
        $names = StaffMember::query()->pluck('name', 'id');

        /** @var Collection<array-key, list<array<string, mixed>>> $marks */
        $marks = Mark::query()->whereIn($by, $ids)->orderBy('created_at')->orderBy('id')->get()->toBase()->groupBy($by)
            ->map(fn (Collection $all): array => array_values($all->map(fn (Mark $m): array => ['id' => $m->id, 'line' => $m->line, 'words' => (string) $m->words, 'photo' => $m->photo && $m->gone_at === null, 'gone' => $m->gone_at === null ? '' : "{$m->gone_why} ({$names->get($m->gone_by)})"])->all()));

        return $marks;
    }

    /** @return array<string, mixed> */
    public function risks(Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $today = $country->today()->toDateString();
        $names = StaffMember::query()->pluck('name', 'id');
        $risks = Risk::query()->orderByRaw("case state when 'open' then 0 else 1 end")->orderByRaw('likely * bad desc')->orderBy('look_on')->orderBy('number')->limit(self::MOST)->get();
        $lines = RiskLine::query()->whereIn('risk_id', $risks->modelKeys())->orderByDesc('id')->get()->groupBy('risk_id');
        $tasks = QualityTask::query()->whereIn('risk_id', $risks->modelKeys())->orderBy('due_on')->orderBy('id')->get()->groupBy('risk_id');
        $rows = array_values($risks->map(fn (Risk $r): array => [
            ...$this->risk($r, $names, $today), 'plan' => $r->plan, 'forId' => $r->for_id, 'mine' => $r->for_id === $me->id,
            'lines' => array_values($lines->get($r->id, collect())->map(fn (RiskLine $l): array => ['id' => $l->id, 'size' => $l->likely * $l->bad, 'level' => $this->rules->level($l->likely * $l->bad), 'words' => $l->words, 'by' => (string) $names->get($l->by_id), 'at' => $this->day($l->created_at, $country)])->all()),
            'tasks' => array_values($tasks->get($r->id, collect())->map(fn (QualityTask $t): array => ['id' => $t->id, 'title' => $t->title, 'who' => (string) $names->get($t->for_id), 'due' => $t->due_on, 'done' => $t->done_at !== null && $t->look !== 'wait'])->all()),
        ])->all());
        $open = array_filter($rows, fn (array $r): bool => $r['open']);

        return [
            'rows' => $rows, 'lead' => $me->may(Ability::HandleSafety), 'today' => $today, 'words' => $this->words(), 'team' => $me->may(Ability::HandleSafety) ? array_values(StaffMember::query()->where('status', 'active')->get()->sortBy('name')->map(fn (StaffMember $m): array => ['id' => $m->id, 'name' => $m->name])->all()) : [],
            'numbers' => ['open' => count($open), 'high' => count(array_filter($open, fn (array $r): bool => $r['level'] === 'high')), 'late' => count(array_filter($open, fn (array $r): bool => $r['late'])), 'smaller' => count(array_filter($rows, fn (array $r): bool => ! $r['open'] || $r['size'] < $r['first']))],
        ];
    }

    /** @return array{likely: list<string>, bad: list<string>} */
    public function words(): array
    {
        $own = Scale::query()->first();

        return ['likely' => $own->likely ?? $this->rules->likely, 'bad' => $own->bad ?? $this->rules->bad];
    }

    /**
     * For the phone: everything that is needed to walk without internet.
     *
     * @param  list<array<string, mixed>>  $lists
     * @param  list<array<string, mixed>>  $tasks
     * @return array<string, mixed>
     */
    public function pack(Centre $centre, StaffMember $me, array $lists, array $tasks): array
    {
        $lines = CheckList::query()->where('active', true)->get()->keyBy('id');
        $places = CheckRound::query()->toBase()->where('created_at', '>', now()->subDays(180))->distinct()->orderBy('place')->get(['list_id', 'place'])->groupBy('list_id');
        $rows = $this->policies->page($centre, $me)['rows'];

        return [
            'meId' => $me->id, 'centre' => $centre->id, 'walks' => $me->may(Ability::LookAround),
            'lists' => array_values(array_map(fn (array $l): array => [...$l, 'lines' => $lines[$l['id']]->lines, 'places' => array_values($places->get($l['id'], collect())->pluck('place')->take(12)->all())], array_filter($lists, fn (array $l): bool => $l['active'] && $l['kind'] === 'ticks' && $lines->has($l['id'])))),
            'tasks' => array_values(array_filter($tasks, fn (array $t): bool => $t['mine'] && $t['done'] === null)), 'policies' => array_values(array_map(fn (array $r): array => ['id' => $r['id'], 'name' => $r['name']], array_filter($rows, fn (array $r): bool => $r['number'] !== null && $r['mustRead'] && ! $r['read']))),
        ];
    }

    /** @return array<string, mixed> Everything of some months in one place, to look at and to print */
    public function folder(Centre $centre, string $from, string $to): array
    {
        $country = Country::of($centre->country);
        $today = $country->today()->toDateString();
        [$start, $end] = [Carbon::parse($from, $country->timezone)->utc(), Carbon::parse($to, $country->timezone)->addDay()->utc()];
        $names = StaffMember::query()->pluck('name', 'id');
        $lists = CheckList::query()->get()->keyBy('id');
        $rounds = CheckRound::query()->where('created_at', '>=', $start)->where('created_at', '<', $end)->orderByDesc('created_at')->orderByDesc('id')->limit(self::MOST)->get();
        $timed = $this->timed($lists, $start, $end, $country);
        $tasks = QualityTask::query()->where(fn ($q) => $q->whereNotNull('round_id')->orWhereNotNull('risk_id'))->where('created_at', '<', $end)->where(fn ($q) => $q->where('created_at', '>=', $start)->orWhereNull('done_at')->orWhere('done_at', '>=', $start))->orderByDesc('created_at')->orderByDesc('id')->limit(self::MOST)->get();
        $places = CheckRound::query()->whereKey($tasks->pluck('round_id')->filter()->unique()->all())->pluck('place', 'id');
        $proof = $this->marksOf('task_id', $tasks->modelKeys());
        $before = $this->marksOf('round_id', array_values(array_unique([...$tasks->pluck('round_id')->filter()->all(), ...$rounds->modelKeys()])));
        $done = $tasks->filter(fn (QualityTask $t): bool => $t->done_at !== null && $t->done_at->gte($start) && $t->done_at->lt($end));
        $intime = $done->filter(fn (QualityTask $t): bool => $this->day($t->done_at ?? now(), $country) <= $t->due_on)->count();
        $policies = array_values(array_filter($this->policies->rows($centre), fn (array $r): bool => $r['number'] !== null));
        $must = array_sum(array_map(fn (array $r): int => count($r['must']), $policies));
        $has = array_sum(array_map(fn (array $r): int => count(array_intersect($r['must'], $r['has'])), $policies));
        $risks = Risk::query()->where('created_at', '<', $end)->where(fn ($q) => $q->where('state', 'open')->orWhere('updated_at', '>=', $start))->orderByRaw('likely * bad desc')->orderBy('number')->limit(self::MOST)->get();
        $day = fn (Carbon $c): string => $this->day($c, $country);
        [$good, $seen] = [(int) $rounds->sum('good'), (int) $rounds->sum('seen')];

        return [
            'from' => $from, 'to' => $to, 'today' => $today, 'centre' => $this->looks->of($centre)->name(), 'words' => $this->words(),
            'numbers' => ['walks' => $timed['all'], 'inTime' => $timed['good'], 'good' => $good, 'seen' => $seen, 'repaired' => $done->count(), 'repairedInTime' => $intime, 'must' => $must, 'has' => $has],
            'months' => SpecialistBook::perMonth($timed['goodDays'], $timed['lateDays'], $country),
            'walks' => array_values($rounds->map(fn (CheckRound $r): array => ['id' => $r->id, 'at' => $day($r->created_at), 'sent' => $r->sent_at === null || $day($r->sent_at) === $day($r->created_at) ? null : $day($r->sent_at), 'list' => (string) $lists->get($r->list_id)?->name, 'place' => $r->place, 'by' => (string) $names->get($r->done_by), 'good' => $r->good, 'seen' => $r->seen, 'missing' => array_values(array_map(fn (array $a): string => $a['text'], array_filter($r->answers, fn (array $a): bool => ($a['answer'] ?? '') === 'no')))])->all()),
            'repairs' => array_values($tasks->map(fn (QualityTask $t): array => [
                'id' => $t->id, 'title' => $t->title, 'place' => (string) $places->get((string) $t->round_id), 'who' => (string) $names->get($t->for_id), 'due' => $t->due_on, 'done' => $t->done_at === null ? null : $day($t->done_at), 'note' => (string) $t->note, 'look' => $t->look, 'looked' => $t->looked_by === null ? '' : (string) $names->get($t->looked_by), 'alone' => $t->alone,
                'late' => $t->done_at === null && $t->due_on < $today, 'before' => array_values(array_filter($before->get((string) $t->round_id, []), fn (array $m): bool => $m['line'] === $t->line && $m['photo'])), 'after' => array_values(array_filter($proof->get($t->id, []), fn (array $m): bool => $m['photo'])),
            ])->all()),
            'policies' => array_map(fn (array $r): array => ['id' => $r['id'], 'name' => $r['name'], 'number' => $r['number'], 'until' => $r['until'], 'over' => $r['days'] !== null && $r['days'] < 0, 'readers' => count(array_intersect($r['must'], $r['has'])), 'people' => count($r['must'])], $policies),
            'risks' => array_values($risks->map(fn (Risk $r): array => $this->risk($r, $names, $today))->all()), 'findings' => InspectionFinding::query()->whereNot('state', 'closed')->count(), 'more' => $rounds->count() === self::MOST || $tasks->count() === self::MOST,
        ];
    }

    /** @return Collection<int, QualityTask> Done, and somebody else has to look */
    private function toLook(StaffMember $me): Collection
    {
        return QualityTask::query()->where('look', 'wait')->when(! PolicyReport::alone($me), fn ($q) => $q->where('done_by', '<>', $me->id))->get(['id', 'centre_id'])->toBase();
    }

    /**
     * In time: not more days since the walk before than the list says. A list that waits now counts as late.
     *
     * @param  Collection<string, CheckList>  $lists
     * @return array{all: int, good: int, goodDays: list<string>, lateDays: list<string>}
     */
    private function timed(Collection $lists, Carbon $start, Carbon $end, Country $country): array
    {
        [$good, $late] = [[], []];

        foreach (CheckRound::query()->toBase()->where('created_at', '<', $end)->orderBy('created_at')->orderBy('id')->get(['list_id', 'created_at'])->groupBy('list_id') as $id => $all) {
            $every = $lists->get((string) $id)->every ?? 0;
            $last = null;

            foreach ($all as $r) {
                $at = Carbon::parse($r->created_at);
                $on = $this->day($at, $country);

                if ($at->gte($start)) {
                    $last === null || Carbon::parse($last)->diffInDays(Carbon::parse($on)) <= $every ? $good[] = $on : $late[] = $on;
                }

                $last = $on;
            }

            $today = $country->today()->toDateString();
            $lists->get((string) $id)?->active && $last !== null && $end->isFuture() && Carbon::parse($last)->diffInDays(Carbon::parse($today)) > $every && $late[] = $today;
        }

        return ['all' => count($good) + count($late), 'good' => count($good), 'goodDays' => $good, 'lateDays' => $late];
    }

    /**
     * @param  Collection<array-key, mixed>  $names
     * @return array<string, mixed>
     */
    private function risk(Risk $r, Collection $names, string $today): array
    {
        $size = $r->likely * $r->bad;

        return ['id' => $r->id, 'number' => $r->number, 'title' => $r->title, 'likely' => $r->likely, 'bad' => $r->bad, 'size' => $size, 'first' => $r->first, 'level' => $this->rules->level($size), 'who' => (string) $names->get($r->for_id), 'look' => $r->look_on, 'open' => $r->state === 'open', 'late' => $r->state === 'open' && $r->look_on < $today];
    }

    private function day(Carbon $at, Country $country): string
    {
        return $at->copy()->setTimezone($country->timezone)->toDateString();
    }
}
