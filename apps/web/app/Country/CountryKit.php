<?php

declare(strict_types=1);

namespace App\Country;

use App\Activity\ActivityLog;
use App\Centres\Centre;
use App\Identity\HqMember;
use App\Refusal;
use App\Updates\UpdateRules;
use App\Updates\Updates;
use App\Watch\Cell;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What must be known before a centre may open in a country, what is known, and who has checked it.
 * It never opens a country. That stays with the owners, after the last point is checked.
 *
 * @phpstan-type Item array{key: string, group: string, work: string, title: string, ask: string}
 * @phpstan-type Point array{key: string, group: string, work: string, title: string, ask: string, words: string, built: bool, mark: string, state: 'empty'|'said'|'checked'|'doubt', last: ?array{person: string, source: string, on: ?string, by: string, words: string}, before: list<array{kind: string, words: string, person: string, source: string, on: ?string, by: string, at: string}>}
 */
final readonly class CountryKit
{
    public const string UPDATE = 'countries';

    /** @var array{works: array<string, array{title: string, one: string}>, groups: list<array{key: string, title: string, area: string}>, items: list<Item>} */
    public array $rules;

    public function __construct(string $file, private Updates $updates, private UpdateRules $news, private ActivityLog $log)
    {
        $this->rules = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
    }

    public function on(): bool
    {
        return $this->updates->out()->has(self::UPDATE) || $this->updates->rows()->get(self::UPDATE)?->state === 'done';
    }

    /** @return array<string, string> Code and name: those in the program, and those that HQ prepares */
    public function names(): array
    {
        $built = array_map(fn (Country $c): string => $c->title, array_filter(Country::all(), fn (Country $c): bool => ! $c->test || ! app()->isProduction()));

        return [...$built, ...array_map(strval(...), DB::table('country_plans')->whereNotIn('code', array_keys(Country::all()))->orderBy('title')->pluck('title', 'code')->all())];
    }

    /** @return array<string, mixed> */
    public function board(): array
    {
        $names = $this->names();
        $lines = $this->lines(array_keys($names));
        $rows = [];
        $open = array_map(fn (): int => 0, $this->rules['works']);

        foreach ($names as $code => $title) {
            $points = $this->points($code, $lines->get($code, collect()));
            $row = $this->sum($code, $title, $points);
            $rows[] = $row;

            foreach ($row['test'] ? [] : $points as $p) {
                $open[$p['work']] += $p['state'] === 'checked' ? 0 : 1;
            }
        }

        $first = Carbon::today(Country::zone())->startOfMonth()->subMonthsNoOverflow(5);
        $checks = CountryLine::query()->toBase()->where('kind', 'checked')->where('created_at', '>=', $first)->whereNot('country', 'XT')->selectRaw("to_char(created_at at time zone ?, 'YYYY-MM') as month, count(*) as n", [Country::zone()])->groupBy('month')->pluck('n', 'month');
        $months = array_map(fn (int $i): Carbon => $first->copy()->addMonthsNoOverflow($i), range(0, 5));

        return [
            'rows' => $rows, 'all' => count($this->rules['items']), 'here' => Country::here()->code,
            'works' => array_values(array_filter(array_map(fn (string $k): array => ['name' => $this->rules['works'][$k]['title'], 'value' => $open[$k]], array_keys($open)), fn (array $w): bool => $w['value'] > 0)),
            'months' => ['labels' => array_map(fn (Carbon $m): string => $m->format('M'), $months), 'checked' => array_map(fn (Carbon $m): int => (int) ($checks[$m->format('Y-m')] ?? 0), $months)],
        ];
    }

    /** @return array<string, mixed> */
    public function page(string $code, ?HqMember $me = null): array
    {
        $title = $this->title($code);
        $points = $this->points($code, $this->lines([$code])->get($code, collect()));
        $country = Country::all()[$code] ?? null;
        $year = Carbon::today(Country::zone());

        return [
            ...$this->sum($code, $title, $points), 'here' => Country::here()->code === $code, 'today' => $year->toDateString(),
            'groups' => $this->rules['groups'], 'points' => $points, 'works' => $this->rules['works'],
            'free' => $country === null ? [] : array_values(array_filter(array_map(fn (int $i): ?array => ($name = $country->holiday($day = $year->copy()->addDays($i))) === null ? null : ['day' => $day->toDateString(), 'name' => $name], range(0, 364)))),
            'shut' => $country === null ? [] : $this->shut($country),
            'extra' => $country === null || $me === null ? null : app(FreeDays::class)->list($code, $me),
        ];
    }

    /** Every point is checked by somebody who knows it. */
    public function isChecked(string $code): bool
    {
        return ! in_array(false, array_map(fn (array $p): bool => $p['state'] === 'checked', $this->points($code, $this->lines([$code])->get($code, collect()))), true);
    }

    /** @return array<string, mixed> One paper for one person, to take along */
    public function paper(string $code, string $work): array
    {
        $one = $this->rules['works'][$work] ?? abort(404);

        return ['code' => $code, 'title' => $this->title($code), 'who' => $one['one'], 'day' => Carbon::today(Country::zone())->toDateString(), 'points' => array_values(array_filter($this->points($code, $this->lines([$code])->get($code, collect())), fn (array $p): bool => $p['work'] === $work))];
    }

    public function add(string $code, string $title, HqMember $by): void
    {
        isset($this->names()[$code]) && throw new Refusal('This country is on the list already.');
        DB::transaction(function () use ($code, $title, $by): void {
            DB::table('country_plans')->insert(['code' => $code, 'title' => $title, 'by' => $by->name, 'created_at' => now()]);
            $this->log->hq($by, 'country.added', ['country' => $title]);
        });
    }

    /** @param  array{kind: string, words: string, person: string, source: string, on: ?string, mark: string}  $said */
    public function say(string $code, string $item, array $said, HqMember $by): void
    {
        $title = $this->title($code);
        DB::transaction(function () use ($code, $item, $said, $by, $title): void {
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ["country-{$code}"]);
            $point = array_find($this->points($code, $this->lines([$code])->get($code, collect())), fn (array $p): bool => $p['key'] === $item) ?? abort(404);
            hash_equals($point['mark'], $said['mark']) || throw new Refusal('Somebody has changed this answer a moment ago. Read it again first.');

            if ($said['kind'] === 'said') {
                $point['built'] && throw new Refusal('This stands in the program and is tested with it. Write down what is wrong, then it changes with the next update.');
                $said['words'] !== $point['words'] || throw new Refusal('This is what stands there already.');
            } else {
                $point['words'] !== '' || throw new Refusal('There is no answer yet that somebody could check.');
            }

            CountryLine::create(['country' => $code, 'item' => $item, 'kind' => $said['kind'], 'words' => $said['words'], 'mark' => $said['kind'] === 'said' ? self::mark($said['words']) : $point['mark'], 'person' => $said['person'], 'source' => $said['source'], 'on_day' => $said['on'], 'by' => $by->name, 'hq_member_id' => $by->id]);
            $this->log->hq($by, "country.{$said['kind']}", ['country' => $title, 'point' => $point['title']]);
        });
    }

    private function title(string $code): string
    {
        return $this->names()[$code] ?? abort(404);
    }

    /**
     * @param  list<string>  $codes
     * @return Collection<string, Collection<int, CountryLine>>
     */
    private function lines(array $codes): Collection
    {
        return CountryLine::query()->whereIn('country', $codes)->orderBy('id')->get()->toBase()->groupBy('country');
    }

    /**
     * @param  Collection<int, CountryLine>  $lines
     * @return list<Point>
     */
    private function points(string $code, Collection $lines): array
    {
        $country = Country::all()[$code] ?? null;
        $built = $country === null ? [] : $this->built($country);
        $by = $lines->groupBy('item');

        /** @var list<Point> $points */
        $points = array_map(function (array $i) use ($built, $by): array {
            $own = $by->get($i['key'], collect());
            $words = $built[$i['key']] ?? (string) $own->where('kind', 'said')->last()?->words;
            $mark = self::mark($words);
            $last = $words === '' ? null : $own->whereIn('kind', ['checked', 'doubt'])->where('mark', $mark)->last();
            $show = fn (CountryLine $l): array => ['person' => $l->person, 'source' => $l->source, 'on' => $l->on_day, 'by' => $l->by, 'words' => $l->words];

            return [
                ...$i, 'words' => $words, 'built' => isset($built[$i['key']]), 'mark' => $mark,
                'state' => $words === '' ? 'empty' : ($last === null ? 'said' : ($last->kind === 'checked' ? 'checked' : 'doubt')),
                'last' => $last === null ? null : $show($last),
                'before' => array_values($own->reverse()->take(20)->map(fn (CountryLine $l): array => ['kind' => $l->kind, ...$show($l), 'at' => $l->created_at->copy()->setTimezone(Country::zone())->format('Y-m-d H:i')])->all()),
            ];
        }, $this->rules['items']);

        return $points;
    }

    /**
     * @param  list<Point>  $points
     * @return array<string, mixed>
     */
    private function sum(string $code, string $title, array $points): array
    {
        $many = array_count_values(array_column($points, 'state'));
        $own = Country::here()->code === $code;
        $cells = array_values(Cell::query()->orderBy('name')->get()->filter(fn (Cell $c): bool => ($c->report['country'] ?? null) === $code)->map(fn (Cell $c): array => ['name' => $c->title, 'place' => (string) ($c->report['place'] ?? ''), 'used' => (int) ($c->report['used'] ?? 0), 'own' => false])->all());
        $own && array_unshift($cells, ['name' => config()->string('platform.cell'), 'place' => config()->string('platform.data_place'), 'used' => Centre::query()->whereNull('practice_of')->count(), 'own' => true]);

        return [
            'code' => $code, 'title' => $title, 'test' => isset(Country::all()[$code]) && Country::all()[$code]->test, 'built' => isset(Country::all()[$code]),
            'checked' => $many['checked'] ?? 0, 'said' => $many['said'] ?? 0, 'doubt' => $many['doubt'] ?? 0, 'empty' => $many['empty'] ?? 0, 'cells' => $cells,
        ];
    }

    /** @return array<string, string> What the program knows about a country, in words */
    private function built(Country $c): array
    {
        $languages = array_column(json_decode((string) file_get_contents(base_path('../../packages/domain/words/languages.json')), true, flags: JSON_THROW_ON_ERROR), 'title', 'key');
        $shut = $this->shut($c);

        return [
            'languages' => implode(', ', ['English', ...array_map(fn (string $k): string => $languages[$k] ?? $k, $c->languages)]),
            'id' => $c->id === null ? 'Passport only' : "{$c->id['title']}. {$c->id['hint']} Or a passport",
            'phone' => "{$c->phone['example']}, or +{$c->phone['code']} in front",
            'emergency' => implode(', ', array_map(fn (array $n): string => "{$n['title']}: {$n['number']}", $c->emergency)),
            'days' => $c->week().'. '.count($c->holidays()).' holidays: '.implode(', ', array_column($c->holidays(), 'title')).($c->movesOn() ? '. When one falls on a Sunday, the Monday is free too' : ''),
            'currency' => "{$c->currency}, written like {$c->sign}1".$c->format['thousands'].'520'.($c->format['decimals'] === 0 ? ', without cents' : "{$c->format['point']}50"),
            'tax' => implode(', then ', array_map(fn (array $r): string => rtrim(rtrim(number_format($r['basisPoints'] / 100, 2, '.', ''), '0'), '.')."% from {$r['from']}", $c->rates())),
            'bill' => "The tax number of the centre. {$c->vatNumberHint} Above ".$c->money($c->fullInvoiceAbove).' also the address of the buyer',
            'funds' => 'People can type any name. We suggest: '.implode(', ', $c->medicalAids),
            'council' => "{$c->offices['council']['name']}, for example {$c->offices['council']['example']}",
            ...($c->hasRulesFor('scripts') ? ['scripts' => 'Written in the program, see docs/decisions and page Prescriptions'] : []),
            'functions' => $shut === [] ? 'All are written' : count($shut).' stay closed: '.implode(', ', $shut),
        ];
    }

    /** @return list<string> */
    public function shut(Country $c): array
    {
        $out = [...($c->hasRulesFor('scripts') ? [] : ['Prescriptions']), ...($c->hasRulesFor('store') ? [] : ['Store'])];

        foreach ($this->news->all as $key => $n) {
            $this->news->hasRules($key, $c) || $out[] = $n['title'];
        }

        return $out;
    }

    public static function mark(string $words): string
    {
        return hash('sha256', $words);
    }
}
