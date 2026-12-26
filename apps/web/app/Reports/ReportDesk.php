<?php

declare(strict_types=1);

namespace App\Reports;

use App\Access\Ability;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Refusal;
use App\Updates\Updates;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Answers a question about the centre. The only way out of this folder: what leaves here went through the shield.
 *
 * @phpstan-type Row array{name: string, now: ?int, before: ?int, hidden: bool, hiddenBefore: bool}
 * @phpstan-type Answer array{measure: string, title: string, about: string, unit: string, area: string, split: string, splitTitle: string, ordered: bool, from: string, to: string, beforeFrom: string, beforeTo: string, total: ?int, before: ?int, rows: list<Row>, small: int, made: string}
 */
final readonly class ReportDesk
{
    public const string UPDATE = 'reports';

    private const int SECONDS = 20;

    public function __construct(private ReportRules $rules, private Counter $counter, private Updates $updates) {}

    /** Null: this person may not know it. */
    public function mayAsk(StaffMember $me, string $measure, string $split): bool
    {
        $about = $this->rules->measures[$measure];
        $needs = $this->rules->splits[$split]['needs'] ?? null;

        return $me->may(Ability::SeeReports) && $me->may(self::ability($about['needs'])) && ($needs === null || $me->may(self::ability($needs)));
    }

    /** @return Answer */
    public function answer(Question $q, Centre $centre, StaffMember $me): array
    {
        $this->mayAsk($me, $q->measure, $q->split) || throw new Refusal('This report is for other roles. Ask the owner of your centre.');
        $country = Country::of($centre->country);
        $key = 'report:'.$centre->id.':'.$country->today()->toDateString().':'.hash('sha256', json_encode($q->facts(), JSON_THROW_ON_ERROR));

        return Cache::remember($key, now()->addMinutes($this->rules->number('cacheMinutes')), fn (): array => $this->count($q, $country));
    }

    /** @return Answer */
    private function count(Question $q, Country $country): array
    {
        $days = Days::of($q->period, $country);
        [$measure, $split] = [$this->rules->measures[$q->measure], $this->rules->splits[$q->split]];

        try {
            // A heavy question must not hold up the desk.
            DB::statement('set local statement_timeout = '.self::SECONDS * 1000);
            [$now, $before] = [$this->shielded($q, $days->now(), $country), $this->shielded($q, $days->before(), $country)];
            DB::statement('set local statement_timeout = 0');
        } catch (QueryException $e) {
            throw $e->getCode() === '57014' ? new Refusal('This takes too long. Choose fewer days, or take a filter out.') : $e;
        } finally {
            $this->counter->forget();
        }

        $names = $this->counter->names($q->split, $country);
        $rows = [];

        foreach (array_map(strval(...), array_keys($now['rows'] + ($split['ordered'] ? [] : $before['rows']))) as $i => $key) {
            // Days have other names in the time before, so they stand next to each other by their place.
            $old = in_array($q->split, ['day', 'week', 'month'], true) ? array_keys($before['rows'])[$i] ?? '' : $key;
            [$a, $b] = [$now['rows'][$key] ?? ['value' => 0, 'hidden' => false], $before['rows'][$old] ?? ['value' => 0, 'hidden' => false]];
            $rows[] = ['name' => $this->name($q->split, $key, $names), 'now' => $a['value'], 'before' => $b['value'], 'hidden' => $a['hidden'], 'hiddenBefore' => $b['hidden']];
        }

        $small = 0;

        if (! $split['ordered']) {
            // That a group exists can already say too much, so its name goes too.
            $small = count(array_filter($rows, fn (array $r): bool => $r['hidden']));
            $rows = array_values(array_filter($rows, fn (array $r): bool => ! $r['hidden'] && ((int) $r['now'] !== 0 || (int) $r['before'] !== 0)));
            usort($rows, fn (array $a, array $b): int => (int) $b['now'] <=> (int) $a['now'] ?: strcmp($a['name'], $b['name']));
        }

        return [
            'measure' => $q->measure, 'title' => $measure['title'], 'about' => $measure['about'], 'unit' => $measure['unit'], 'area' => $measure['area'],
            'split' => $q->split, 'splitTitle' => $split['title'], 'ordered' => $split['ordered'],
            'from' => $days->now()[0], 'to' => $days->now()[1], 'beforeFrom' => $days->before()[0], 'beforeTo' => $days->before()[1],
            'total' => $now['total'], 'before' => $before['total'], 'rows' => $rows, 'small' => $small, 'made' => now($country->timezone)->format('j M Y, H:i'),
        ];
    }

    /**
     * @param  array{string, string}  $days
     * @return array{total: ?int, rows: array<string, array{value: ?int, hidden: bool}>}
     */
    private function shielded(Question $q, array $days, Country $country): array
    {
        $parts = $this->counter->parts($q, $days, $country);
        $unit = $this->rules->measures[$q->measure]['unit'];
        $all = $this->together($parts);

        if (! $q->isAboutPatients($this->rules)) {
            return ['total' => $all->value($q->measure), 'rows' => array_map(fn (Part $p): array => ['value' => $p->value($q->measure), 'hidden' => false], $parts)];
        }

        $shield = new Shield($this->rules->number('safe'), $this->rules->number('round'), $this->rules->number('roundMoney'));
        $hidden = array_fill_keys($shield->hidden($parts), true);
        $showAll = $shield->mayShow($all);

        // Whom a filter leaves out must be nobody or enough people. Else two answers, with and without the filter, would tell about them.
        foreach ($this->leftOut($q) as [$other, $not]) {
            $rest = $this->counter->parts($other, $days, $country, $not);
            $showAll = $showAll && $shield->mayShow($this->together($rest));

            foreach ($rest as $key => $part) {
                isset($parts[$key]) && ! $shield->mayShow($part) && $hidden[$key] = true;
            }
        }

        // One hidden group next to a sum is not hidden.
        if ($showAll && count($hidden) === 1) {
            $open = array_filter($parts, fn (Part $p, int|string $key): bool => ! isset($hidden[$key]) && $p->people !== [], ARRAY_FILTER_USE_BOTH);
            uasort($open, fn (Part $a, Part $b): int => count($a->people) <=> count($b->people));
            $open === [] ? $showAll = false : $hidden[array_key_first($open)] = true;
        }

        $rows = [];

        foreach ($parts as $key => $part) {
            $rows[$key] = isset($hidden[$key]) ? ['value' => null, 'hidden' => true] : ['value' => $shield->round($part->value($q->measure), $unit), 'hidden' => false];
        }

        return ['total' => $showAll ? $shield->round($all->value($q->measure), $unit) : null, 'rows' => $rows];
    }

    /** @return list<array{Question, string}> Each filter turned around, with the other filter and without it */
    private function leftOut(Question $q): array
    {
        $turned = [];

        foreach (array_keys($q->filters) as $key) {
            $turned[] = [$q, $key];
            count($q->filters) > 1 && $turned[] = [$q->with([$key => $q->filters[$key]]), $key];
        }

        return $turned;
    }

    /** @param  array<string, Part>  $parts */
    private function together(array $parts): Part
    {
        $all = new Part;

        foreach ($parts as $part) {
            $all->join($part);
        }

        return $all;
    }

    /** @param  array<string, string>  $names */
    private function name(string $split, string $key, array $names): string
    {
        return match ($split) {
            'day' => Carbon::parse($key)->format('j M'), 'week' => Carbon::parse($key)->format('j M'), 'month' => Carbon::parse("{$key}-01")->format('M Y'),
            'hour' => sprintf('%02d:00', (int) $key), default => $names[$key] ?? 'Not known',
        };
    }

    /** What this person can put together, and which reports are ready.
     *
     * @return array<string, mixed>
     */
    public function blocks(StaffMember $me, Centre $centre): array
    {
        $words = [];

        foreach (Question::FILTERS as $key) {
            $words[$key] = array_map(fn (int|string $v, string $name): array => ['value' => (string) $v, 'name' => $name], array_keys($n = $this->counter->names($key, Country::of($centre->country))), $n);
        }

        return [
            'measures' => array_values(array_map(fn (array $m): array => ['splits' => array_values(array_filter($m['splits'], fn (string $s): bool => $this->mayAsk($me, $m['key'], $s)))] + $m, array_filter($this->rules->measures, fn (array $m): bool => $me->may(self::ability($m['needs'])) && $this->here($m, $centre)))),
            'splits' => array_values($this->rules->splits), 'periods' => array_values($this->rules->periods()), 'filters' => $words,
            'every' => array_map(fn (string $k, string $t): array => ['key' => $k, 'title' => $t], array_keys($this->rules->every()), $this->rules->every()),
        ];
    }

    /** @return list<array{key: string, title: string, measure: string, split: string, period: string, area: string, about: string}> */
    public function ready(StaffMember $me, Centre $centre): array
    {
        $ready = array_filter($this->rules->ready(), fn (array $r): bool => $this->mayAsk($me, $r['measure'], $r['split']) && $this->here($this->rules->measures[$r['measure']], $centre));

        return array_values(array_map(fn (array $r): array => [...$r, 'area' => $this->rules->measures[$r['measure']]['area'], 'about' => $this->rules->measures[$r['measure']]['title'].', by '.mb_strtolower($this->rules->splits[$r['split']]['title'])], $ready));
    }

    /**
     * Some of what is counted is new itself. Without it there is nothing to count.
     *
     * @param  array{needs: string, of?: string, ...}  $measure
     */
    private function here(array $measure, Centre $centre): bool
    {
        $of = $measure['of'] ?? match ($measure['needs']) {
            'SeeShelf' => 'shelf', 'SeeMachines' => 'machines', default => null,
        };

        return $of === null || $this->updates->has($of, $centre);
    }

    private static function ability(string $name): Ability
    {
        $ability = constant(Ability::class.'::'.$name);

        return $ability instanceof Ability ? $ability : throw new \LogicException("No such ability: {$name}");
    }
}
