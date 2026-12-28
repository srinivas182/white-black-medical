<?php

declare(strict_types=1);

namespace App\ResultWatch;

use App\Centres\Centre;
use App\Country\Country;
use App\TestWords\TestWordDesk;
use App\Updates\UpdateDesk;
use App\Updates\UpdateRules;
use App\Updates\Updates;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Results for everyone, on one page of HQ. */
final readonly class ResultWatchReport
{
    private const int MOST = 60;

    public function __construct(private ResultWatchRules $rules, private ResultWatch $watch, private Updates $updates, private UpdateRules $news, private UpdateDesk $desk, private TestWordDesk $texts) {}

    /** @return array<string, mixed> */
    public function page(bool $maySet, bool $mayUpdate): array
    {
        $at = $this->watch->countedAt();
        $weeks = $this->weeks();

        return [
            'counted' => $at?->setTimezone(Country::zone())->format('Y-m-d H:i'), 'looks' => $this->watch->looks(), ...$this->functions(),
            'weeks' => $weeks, 'texts' => $this->byText(), 'leastCentres' => $this->rules->number('leastCentres'), 'enough' => $this->rules->number('enoughWords'), 'days' => $this->rules->number('days'), 'maySet' => $maySet, 'mayUpdate' => $mayUpdate,
        ];
    }

    public function enough(): int
    {
        return $this->rules->number('enoughWords');
    }

    /**
     * For the page of our words: the words of now against the words before them.
     *
     * @param  array<string, string>  $marks  Text, and the words of now
     * @return array<string, array{now: array{opened: int, stuck: int}, before: array{opened: int, stuck: int}}>
     */
    public function compare(array $marks): array
    {
        $opened = $this->shownRows()->where('text_key', '<>', 'all')->groupBy(fn (object $r): string => "{$r->text_key} {$r->mark}")->map(fn (Collection $m): int => (int) $m->sum('opened'))->all();
        $stuck = DB::table('test_text_stucks')->selectRaw('text_key, mark, count(*) as n')->groupBy('text_key', 'mark')->get()->mapWithKeys(fn (object $r): array => ["{$r->text_key} {$r->mark}" => (int) $r->n])->all();
        $last = DB::table('test_text_reads')->where('answer', 'yes')->orderBy('created_at')->orderBy('id')->get(['text_key', 'mark'])->groupBy('text_key');
        $out = [];

        foreach ($marks as $key => $mark) {
            $before = $last->get($key)?->pluck('mark')->reject(fn (string $m): bool => $m === $mark)->last();

            if ($before !== null) {
                $of = fn (string $m): array => ['opened' => $opened["{$key} {$m}"] ?? 0, 'stuck' => $stuck["{$key} {$m}"] ?? 0];
                $out[$key] = ['now' => $of($mark), 'before' => $of($before)];
            }
        }

        return $out;
    }

    /** @return list<array{id: string, name: string, needs: list<string>}> Centres that have a function and cannot use it */
    public function held(): array
    {
        return $this->functions(false)['held'];
    }

    /** @return array{functions: list<array<string, mixed>>, held: list<array{id: string, name: string, needs: list<string>}>, heldMore: int} */
    private function functions(bool $short = true): array
    {
        $centres = Centre::query()->where(['status' => 'active', 'cell' => config()->string('platform.cell')])->whereNull('practice_of')->orderBy('name')->get();
        /** @var Collection<string, list<string>> $needs */
        $needs = DB::table('result_needs')->pluck('needs', 'for_centre_id')->map(fn (string $n): array => json_decode($n, true, flags: JSON_THROW_ON_ERROR));
        $functions = $held = [];

        foreach ($this->rules->keys as $key) {
            $row = $this->updates->rows()->get($key);
            $with = $ready = 0;
            $why = [];

            foreach ($centres as $c) {
                $has = $this->updates->has($key, $c);
                $holds = $this->rules->holding($key, $needs->get($c->id, []));
                $with += $has ? 1 : 0;
                $ready += $has && $holds === [] && $needs->has($c->id) ? 1 : 0;

                foreach ($holds as $h) {
                    $why[$h] = ($why[$h] ?? 0) + 1;
                    // No own laboratory is a choice and no problem, so nobody has to be called.
                    $has && $h !== 'no_own' && ! in_array('no_own', $needs->get($c->id, []), true) && $held[$c->id] = ['id' => $c->id, 'name' => $c->name, 'needs' => array_values(array_unique([...($held[$c->id]['needs'] ?? []), $h]))];
                }
            }

            arsort($why);
            $functions[] = [
                'key' => $key, 'title' => $this->news->all[$key]['title'], 'state' => $row->state ?? 'ready', 'percent' => $row->percent ?? 0, 'next' => $row === null ? null : $this->news->after($row->percent), 'has' => $with, 'of' => $centres->count(), 'ready' => $ready,
                'stops' => $row === null || $row->state === 'done' ? null : ($row->state === 'running' ? $this->desk->stops($row, $this->desk->health($row)) : $row->why), 'law' => $this->news->all[$key]['law'] ?? '',
                'why' => array_map(fn (string $h, int $n): array => ['key' => $h, 'many' => $n], array_keys($why), array_values($why)),
            ];
        }

        return ['functions' => $functions, 'held' => $short ? array_slice(array_values($held), 0, self::MOST) : array_values($held), 'heldMore' => max(0, count($held) - self::MOST)];
    }

    /** @return array{labels: list<string>, shown: list<int>, opened: list<int>, asked: list<int>, stuck: list<int>, waits: list<int>, hidden: int} */
    private function weeks(): array
    {
        $from = Carbon::now(Country::zone())->startOfWeek()->subWeeks($this->rules->number('weeks') - 1);
        $days = array_map(fn (int $i): Carbon => $from->copy()->addWeeks($i), range(0, $this->rules->number('weeks') - 1));
        $all = DB::table('result_weeks')->where('text_key', 'all')->where('week', '>=', $from->toDateString())->get()->keyBy('week');
        $seen = $all->where('centres', '>=', $this->rules->number('leastCentres'));
        $stuck = DB::table('test_text_stucks')->where('created_at', '>=', $from->copy()->utc())->selectRaw("to_char(date_trunc('week', created_at at time zone ?), 'YYYY-MM-DD') as week, count(*) as n", [Country::zone()])->groupByRaw('1')->pluck('n', 'week');
        $of = fn (string $what): array => array_map(fn (Carbon $d): int => (int) ($seen->get($d->toDateString())->{$what} ?? 0), $days);
        $waits = array_fill(0, count(ResultMeasure::WAITS) + 1, 0);

        foreach ($seen as $w) {
            foreach (json_decode((string) $w->waits, true, flags: JSON_THROW_ON_ERROR) as $i => $n) {
                $waits[$i] += (int) $n;
            }
        }

        return ['labels' => array_map(fn (Carbon $d): string => $d->format('j M'), $days), 'shown' => $of('shown'), 'opened' => $of('opened'), 'asked' => $of('asked'), 'stuck' => array_map(fn (Carbon $d): int => (int) ($stuck[$d->toDateString()] ?? 0), $days), 'waits' => array_values($waits), 'hidden' => $all->count() - $seen->count()];
    }

    /** @return list<array{key: string, title: string, opened: int, asked: int, stuck: int}> Only the words of now, and only where enough people read them */
    private function byText(): array
    {
        $texts = $this->texts->all();
        $stuck = DB::table('test_text_stucks')->selectRaw('text_key, mark, count(*) as n')->groupBy('text_key', 'mark')->get()->mapWithKeys(fn (object $r): array => ["{$r->text_key} {$r->mark}" => (int) $r->n]);
        $out = [];

        foreach ($this->shownRows()->groupBy('text_key') as $key => $rows) {
            $t = $texts[$key] ?? null;

            if ($t === null) {
                continue;
            }

            $now = $rows->where('mark', $t['mark']);
            $opened = (int) $now->sum('opened');
            $opened >= $this->rules->number('leastCases') && $out[] = ['key' => (string) $key, 'title' => $t['title'], 'opened' => $opened, 'asked' => (int) $now->sum('asked'), 'stuck' => $stuck["{$key} {$t['mark']}"] ?? 0];
        }

        usort($out, fn (array $a, array $b): int => [$b['stuck'] / $b['opened'], $b['opened'], $a['title']] <=> [$a['stuck'] / $a['opened'], $a['opened'], $b['title']]);

        return $out;
    }

    /** @return Collection<int, object{week: string, text_key: string, mark: string, centres: int, opened: int, asked: int}> Never a week that only a few centres made */
    private function shownRows(): Collection
    {
        /** @var Collection<int, object{week: string, text_key: string, mark: string, centres: int, opened: int, asked: int}> */
        return DB::table('result_weeks')->where('centres', '>=', $this->rules->number('leastCentres'))->get();
    }
}
