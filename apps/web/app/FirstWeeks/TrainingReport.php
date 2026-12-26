<?php

declare(strict_types=1);

namespace App\FirstWeeks;

use App\Access\HqAbility;
use App\Country\Country;
use App\Identity\HqMember;
use App\Start\StartRules;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use stdClass;

/** The page Training of HQ. */
final readonly class TrainingReport
{
    private const int SHOWN = 60;

    private const int DAYS = 14;

    public function __construct(private TrainingRules $rules, private StartRules $start) {}

    /** @return array<string, mixed> */
    public function page(): array
    {
        $today = Country::of(config()->string('platform.country'))->today();
        $rows = $this->rows($today);
        $given = DB::table('training_answers as a')->join('trainings as t', 't.id', '=', 'a.training_id')->where('t.starts_at', '>', now()->subDays(30))->groupBy('a.answer')->selectRaw('a.answer, count(*)::int as n')->pluck('n', 'answer');
        $answers = (int) $given->sum();
        $again = $rows->flatMap(fn (array $r): array => $r['again'])->countBy()->sortDesc();

        return [
            'centres' => DB::table('centres')->where('status', 'active')->whereNull('practice_of')->orderByDesc('created_at')->limit(300)->get(['id', 'name'])->sortBy('name')->values()->all(),
            'trainers' => array_values(HqMember::query()->orderBy('name')->get()->filter(fn (HqMember $m): bool => $m->may(HqAbility::OpenCentres))->map(fn (HqMember $m): array => ['id' => $m->id, 'name' => $m->name])->all()),
            'plans' => array_values(Training::query()->with('centre')->where('state', 'planned')->orderBy('starts_at')->limit(100)->get()->map($this->line(...))->all()),
            'rows' => $rows->take(self::SHOWN)->values()->all(), 'more' => max(0, $rows->count() - self::SHOWN), 'today' => $today->toDateString(),
            'numbers' => [
                'centres' => $rows->count(), 'week' => Training::query()->where('state', 'planned')->where('starts_at', '<', $today->copy()->addDays(7))->count(), 'answers' => $answers,
                'alone' => $answers === 0 ? null : (int) round(100 * ($given['alone'] ?? 0) / $answers), 'untrained' => $rows->filter(fn (array $r): bool => in_array('untrained', $r['troubles'], true))->count(),
            ],
            'days' => $this->days($today), 'again' => array_values($again->map(fn (int $n, string $title): array => ['name' => $title, 'value' => $n])->all()),
        ];
    }

    /** @return array<string, mixed> */
    public function line(Training $t): array
    {
        $zone = Country::of($t->centre->country)->timezone;
        $starts = $t->starts_at->copy()->setTimezone($zone);
        $said = $t->state === 'done' ? DB::table('training_answers')->where('training_id', $t->id)->groupBy('answer')->selectRaw('answer, count(*)::int as n')->pluck('n', 'answer')->all() : [];

        return [
            'id' => $t->id, 'centreId' => $t->for_centre_id, 'centre' => $t->centre->name, 'kind' => $t->kind, 'day' => $starts->toDateString(), 'time' => $starts->format('H:i'), 'until' => $t->endsAt()->setTimezone($zone)->format('H:i'), 'minutes' => $t->minutes,
            'topics' => $t->topics, 'trainer' => $t->trainer, 'trainerId' => $t->hq_member_id, 'state' => $t->state, 'note' => $t->note, 'results' => (object) $t->results, 'people' => $t->people,
            'answers' => [...array_fill_keys(array_keys($this->rules->answers), 0), ...$said], 'begun' => $t->state === 'planned' && $t->starts_at->isPast(), 'late' => $t->state === 'planned' && $t->endsAt()->isPast(),
        ];
    }

    /** What waits: trainings that are over and nobody has written down, and centres with bad days. */
    public function waiting(): int
    {
        return Training::query()->where('state', 'planned')->whereRaw("starts_at + minutes * interval '1 minute' < ?", [now()])->count();
    }

    /** @return Collection<int, covariant array<string, mixed>> New centres. Who needs somebody stands first */
    private function rows(Carbon $today): Collection
    {
        $titles = $this->rules->titles();
        $week = $today->copy()->subDays(6)->toDateString();
        $new = $this->newCentres()->leftJoin('centre_starts as s', 's.for_centre_id', '=', 'c.id')->get(['c.id', 'c.name', 'c.country', 'c.created_at', 's.done', 's.skipped', 's.team', 's.practised']);
        $trainings = Training::query()->whereIn('for_centre_id', $this->newCentres()->select('c.id'))->whereIn('state', ['planned', 'done'])->orderBy('starts_at')->get()->groupBy('for_centre_id');
        $moods = DB::table('day_moods')->whereIn('for_centre_id', $this->newCentres()->select('c.id'))->where('day', '>=', $week)->groupBy('for_centre_id', 'mood')->selectRaw('for_centre_id, mood, sum(n)::int as n')->get()->groupBy('for_centre_id');
        $unsure = DB::table('training_answers as a')->join('trainings as t', 't.id', '=', 'a.training_id')->where('a.answer', 'no')->where('t.starts_at', '>', now()->subDays(14))->distinct()->pluck('t.for_centre_id')->flip();

        return $new->map(function (stdClass $c) use ($titles, $trainings, $moods, $unsure): array {
            /** @var Collection<int, Training> $mine */
            $mine = $trainings->get($c->id) ?? collect();
            $zone = Country::of($c->country)->timezone;
            $next = $mine->first(fn (Training $t): bool => $t->state === 'planned' && $t->endsAt()->isFuture());
            $last = $mine->last(fn (Training $t): bool => $t->state === 'done');
            // The newest word about each topic counts.
            $results = $mine->where('state', 'done')->reduce(fn (array $all, Training $t): array => [...$all, ...$t->results], []);
            $again = array_values(array_intersect_key($titles, array_filter($results, fn (string $r): bool => $r !== 'alone')));
            $said = [...['good' => 0, 'ok' => 0, 'bad' => 0], ...($moods->get($c->id)?->pluck('n', 'mood')->all() ?? [])];
            $opened = Carbon::parse($c->created_at);
            $gone = array_unique([...json_decode($c->done ?? '[]', true), ...json_decode($c->skipped ?? '[]', true)]);

            return [
                'id' => $c->id, 'name' => $c->name, 'opened' => $opened->copy()->setTimezone($zone)->toDateString(), 'days' => (int) $opened->diffInDays(now()), 'done' => count($gone), 'of' => count($this->start->steps), 'team' => $c->team ?? 0, 'practised' => $c->practised ?? 0, 'moods' => $said,
                'next' => $next?->starts_at->copy()->setTimezone($zone)->toDateString(), 'last' => $last?->starts_at->copy()->setTimezone($zone)->toDateString(), 'again' => $again,
                'troubles' => array_keys(array_filter([
                    'bad' => $said['bad'] >= 2 && array_sum($said) <= $said['bad'] * 3, 'untrained' => $next === null && $last === null, 'again' => $again !== [] && $next === null,
                    'unsure' => $unsure->has($c->id) && $next === null, 'unpractised' => ($c->team ?? 0) >= 3 && $c->practised * 2 < $c->team && $opened->lt(now()->subDays(3)),
                ])),
            ];
        })->sortBy(fn (array $r): string => (in_array('bad', $r['troubles'], true) ? '0' : ($r['troubles'] !== [] ? '1' : '2')).sprintf('%05d', $r['days']).$r['name'])->values();
    }

    private function newCentres(): Builder
    {
        return DB::table('centres as c')->where('c.status', 'active')->whereNull('c.practice_of')->where('c.created_at', '>=', now()->subDays($this->rules->newDays));
    }

    /** @return array{labels: list<string>, good: list<int>, ok: list<int>, bad: list<int>} */
    private function days(Carbon $today): array
    {
        $days = array_map(fn (int $i): Carbon => $today->copy()->subDays($i), range(self::DAYS - 1, 0));
        $found = DB::table('day_moods')->where('day', '>=', $days[0]->toDateString())->groupBy('day', 'mood')->selectRaw('day, mood, sum(n)::int as n')->get()->mapWithKeys(fn (stdClass $r): array => ["{$r->day}|{$r->mood}" => (int) $r->n]);
        $of = fn (string $mood): array => array_map(fn (Carbon $d): int => (int) ($found["{$d->toDateString()}|{$mood}"] ?? 0), $days);

        return ['labels' => array_map(fn (Carbon $d): string => $d->format('j M'), $days), 'good' => $of('good'), 'ok' => $of('ok'), 'bad' => $of('bad')];
    }
}
