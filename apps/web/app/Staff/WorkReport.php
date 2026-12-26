<?php

declare(strict_types=1);

namespace App\Staff;

use App\Access\Ability;
use App\Access\RoleBook;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Safety\PaperDesk;
use App\Safety\WorkPaper;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** Who is away, what waits for an answer, and what ends. */
final readonly class WorkReport
{
    private const int WEEKS = 8;

    public function __construct(private RoleBook $roles, private PeopleWorkRules $rules, private HandOver $handOver, private PaperDesk $papers) {}

    /** For the menu: questions without an answer. */
    public function waiting(): int
    {
        return StaffLeave::query()->where('state', 'asked')->count();
    }

    /** @return array<string, mixed> */
    public function board(Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $today = $country->today()->toDateString();
        $team = StaffMember::query()->get();
        $here = $team->where('status', '<>', 'stopped')->sortBy('name');
        $works = StaffWork::query()->get()->keyBy('staff_member_id');
        $leaves = StaffLeave::query()->where('last_day', '>=', $country->today()->subYears((int) $this->rules->leave['sickYears'] + 1)->toDateString())->orderBy('first_day')->get();
        $now = $leaves->filter(fn (StaffLeave $l): bool => in_array($l->state, ['asked', 'yes'], true) && ($l->last_day >= $today || $l->state === 'asked'));
        $trainings = Training::query()->where('active', true)->orderBy('title')->get();
        $learned = $this->latest(Learned::query()->with('training')->where('gone', false)->orderByDesc('day')->get());
        $papers = $this->paperLines(WorkPaper::query()->where('gone', false)->whereIn('staff_member_id', $here->modelKeys())->orderBy('ends_on')->get(), $team, $country);
        $names = $team->pluck('name', 'id');
        $rows = $now->sortBy(fn (StaffLeave $l): string => ($l->state === 'asked' ? '0' : '1').$l->first_day)->map(function (StaffLeave $l) use ($team, $country, $me, $names): array {
            $of = $team->firstWhere('id', $l->staff_member_id);

            return $this->line($l, $names, $me, $of === null || $l->state !== 'yes' ? 0 : count($this->handOver->lines($of, $l->first_day, $l->last_day, $country, $me)));
        });
        $lists = $this->trainingLines($trainings, $learned, $here, $today);
        $away = array_fill_keys($this->handOver->awayBetween($today, $today), true);
        $people = $here->map(function (StaffMember $m) use ($works, $leaves, $country, $lists, $papers, $away, $me, $today): array {
            $w = $works->get($m->id);
            $until = isset($away[$m->id]) ? $leaves->where('staff_member_id', $m->id)->where('state', 'yes')->where('first_day', '<=', $today)->where('last_day', '>=', $today)->max('last_day') : null;

            return [
                'id' => $m->id, 'name' => $m->name, 'roles' => implode(', ', array_map($this->roles->title(...), $m->roles)), 'started' => $w?->started_on, 'last' => $w?->last_on, 'week' => $w->week ?? 5, 'yearly' => $w->yearly ?? 15,
                'left' => $this->left($w, $leaves->where('staff_member_id', $m->id), $country), 'away' => isset($away[$m->id]) ? (string) $until : null,
                'missing' => collect($lists)->filter(fn (array $t): bool => in_array($m->id, array_column($t['missing'], 'id'), true))->count(),
                'papers' => count(array_filter($papers, fn (array $p): bool => $p['person'] === $m->id && $p['state'] !== 'good')),
                'open' => $w?->last_on === null ? 0 : count($this->handOver->lines($m, $this->after($w->last_on), $country->today()->addYear()->toDateString(), $country, $me)),
            ];
        });
        $lines = $learned->filter(fn (Learned $l): bool => $l->training->active && $here->contains('id', $l->staff_member_id))->map(fn (Learned $l): array => $this->learnedLine($l, $names, $today));
        $soon = $lines->where('state', '<>', 'good')->count() + count(array_filter($papers, fn (array $p): bool => $p['state'] !== 'good'));

        return [
            'numbers' => ['away' => count($away), 'asked' => $now->where('state', 'asked')->count(), 'open' => (int) $rows->sum('open') + (int) $people->sum('open'), 'renew' => $soon],
            'leaves' => array_values($rows->all()), 'people' => array_values($people->all()), 'trainings' => $lists, 'learned' => array_values($lines->all()), 'papers' => $papers,
            'weeks' => $this->weeks($leaves->where('state', 'yes'), $country), 'today' => $today,
        ];
    }

    /** @return array<string, mixed> What everybody sees about the own work */
    public function mine(Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $today = $country->today()->toDateString();
        $names = StaffMember::query()->pluck('name', 'id');
        $work = StaffWork::query()->where('staff_member_id', $me->id)->first();
        $leaves = StaffLeave::query()->where('staff_member_id', $me->id)->orderByDesc('first_day')->limit(60)->get();
        $learned = $this->latest(Learned::query()->with('training')->where(['staff_member_id' => $me->id, 'gone' => false])->orderByDesc('day')->get())->filter(fn (Learned $l): bool => $l->training->active);
        $lists = $this->trainingLines(Training::query()->where('active', true)->orderBy('title')->get(), $learned, collect([$me]), $today);

        return [
            'leaves' => array_values($leaves->map(fn (StaffLeave $l): array => $this->line($l, $names, $me, 0))->all()), 'left' => $this->left($work, $leaves, $country),
            'papers' => $this->paperLines(WorkPaper::query()->where(['staff_member_id' => $me->id, 'gone' => false])->orderBy('ends_on')->get(), collect([$me]), $country),
            'learned' => array_values($learned->map(fn (Learned $l): array => $this->learnedLine($l, $names, $today))->all()),
            'todo' => array_column(array_filter($lists, fn (array $t): bool => $t['missing'] !== []), 'title'), 'today' => $today, 'started' => $work?->started_on,
        ];
    }

    /** @return array<string, mixed> One page to hand over: days off, or the time after the last day */
    public function cover(StaffMember $of, string $first, string $last, Country $country, StaffMember $me): array
    {
        return ['person' => $of->name, 'first' => $first, 'last' => $last, 'lines' => $this->handOver->lines($of, $first, $last, $country, $me), 'team' => $this->handOver->colleagues($of, $first, min($last, Carbon::parse($first)->addDays(60)->toDateString())), 'names' => $me->may(Ability::SeePatients)];
    }

    public function after(string $day): string
    {
        return Carbon::parse($day)->addDay()->toDateString();
    }

    /**
     * @param  Collection<array-key, string>  $names
     * @return array<string, mixed>
     */
    private function line(StaffLeave $l, Collection $names, StaffMember $me, int $open): array
    {
        return [
            'id' => $l->id, 'personId' => $l->staff_member_id, 'person' => (string) $names->get($l->staff_member_id), 'kind' => $l->kind, 'first' => $l->first_day, 'last' => $l->last_day, 'days' => $l->days, 'state' => $l->state,
            'words' => $l->words ?? '', 'answer' => $l->answer ?? '', 'cover' => $l->cover_id === null ? null : (string) $names->get($l->cover_id), 'proof' => $l->proof, 'mine' => $l->staff_member_id === $me->id, 'open' => $open,
        ];
    }

    /**
     * Used days in the running year of work, and in three years for sick days. Counted by the first day.
     *
     * @param  Collection<int, StaffLeave>  $leaves
     * @return array{yearly: array{of: int, used: int}, sick: array{of: int, used: int}, from: string}
     */
    private function left(?StaffWork $work, Collection $leaves, Country $country): array
    {
        $today = $country->today();
        $began = Carbon::parse($work->started_on ?? $today->copy()->startOfYear()->toDateString());
        $years = $began->isAfter($today) ? 0 : (int) $began->diffInYears(Carbon::parse($today->toDateString()));
        $year = $began->copy()->addYears($years)->toDateString();
        $three = $began->copy()->addYears(intdiv($years, (int) $this->rules->leave['sickYears']) * (int) $this->rules->leave['sickYears'])->toDateString();
        $used = fn (string $kind, string $from): int => (int) $leaves->where('state', 'yes')->where('kind', $kind)->where('first_day', '>=', $from)->sum('days');

        return ['yearly' => ['of' => $work->yearly ?? 15, 'used' => $used('yearly', $year)], 'sick' => ['of' => ($work->week ?? 5) * (int) $this->rules->leave['sickWeeks'], 'used' => $used('sick', $three)], 'from' => $year];
    }

    /**
     * The newest day for each person and training.
     *
     * @param  Collection<int, Learned>  $all
     * @return Collection<int, Learned>
     */
    private function latest(Collection $all): Collection
    {
        return $all->unique(fn (Learned $l): string => "{$l->staff_member_id}:{$l->training_id}")->sortBy(fn (Learned $l): string => $l->ends_on ?? '9999')->values();
    }

    /**
     * @param  Collection<int, Training>  $trainings
     * @param  Collection<int, Learned>  $learned
     * @param  Collection<int, StaffMember>  $people
     * @return list<array{id: string, title: string, months: ?int, have: int, need: int, missing: list<array{id: string, name: string}>}>
     */
    private function trainingLines(Collection $trainings, Collection $learned, Collection $people, string $today): array
    {
        $good = $learned->filter(fn (Learned $l): bool => $l->ends_on === null || $l->ends_on >= $today)->groupBy('training_id');

        return array_values($trainings->map(function (Training $t) use ($good, $people): array {
            $need = $people->filter(fn (StaffMember $m): bool => $t->roles === [] || array_intersect($t->roles, $m->roles) !== []);
            $have = $good->get($t->id)?->pluck('staff_member_id')->all() ?? [];
            $missing = $need->reject(fn (StaffMember $m): bool => in_array($m->id, $have, true));

            return ['id' => $t->id, 'title' => $t->title, 'months' => $t->months, 'have' => $need->count() - $missing->count(), 'need' => $need->count(), 'missing' => array_values($missing->map(fn (StaffMember $m): array => ['id' => $m->id, 'name' => $m->name])->all())];
        })->all());
    }

    /**
     * @param  Collection<array-key, string>  $names
     * @return array<string, mixed>
     */
    private function learnedLine(Learned $l, Collection $names, string $today): array
    {
        $state = $l->ends_on === null || $l->ends_on > Carbon::parse($today)->addDays($this->rules->remindDays)->toDateString() ? 'good' : ($l->ends_on < $today ? 'ended' : 'soon');

        return ['id' => $l->id, 'training' => $l->training->title, 'person' => (string) $names->get($l->staff_member_id), 'personId' => $l->staff_member_id, 'day' => $l->day, 'ends' => $l->ends_on, 'proof' => $l->proof, 'state' => $state];
    }

    /**
     * @param  Collection<int, WorkPaper>  $papers
     * @param  Collection<int, StaffMember>  $team
     * @return list<array<string, mixed>>
     */
    private function paperLines(Collection $papers, Collection $team, Country $country): array
    {
        return array_values($papers->map(function (WorkPaper $p) use ($team, $country): array {
            $left = PaperDesk::left($p, $country);

            return ['id' => $p->id, 'who' => (string) $team->firstWhere('id', $p->staff_member_id)?->name, 'person' => (string) $p->staff_member_id, 'kind' => $p->kind, 'title' => $this->papers->title($p), 'ends' => $p->ends_on, 'left' => $left, 'state' => $left < 0 ? 'ended' : ($left <= 60 ? 'soon' : 'good')];
        })->all());
    }

    /**
     * How many people are away in each of the next weeks.
     *
     * @param  Collection<int, StaffLeave>  $leaves
     * @return array{labels: list<string>, values: list<int>}
     */
    private function weeks(Collection $leaves, Country $country): array
    {
        $monday = $country->today()->startOfWeek();
        $labels = $values = [];

        for ($i = 0; $i < self::WEEKS; $i++) {
            $from = $monday->copy()->addWeeks($i);
            $labels[] = $from->format('j M');
            $values[] = $leaves->where('first_day', '<=', $from->copy()->addDays(6)->toDateString())->where('last_day', '>=', $from->toDateString())->unique('staff_member_id')->count();
        }

        return ['labels' => $labels, 'values' => $values];
    }
}
