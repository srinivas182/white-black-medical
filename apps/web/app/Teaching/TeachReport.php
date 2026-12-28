<?php

declare(strict_types=1);

namespace App\Teaching;

use App\Country\Country;
use App\ResultWatch\ResultWatchReport;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use stdClass;

/** For HQ: which centres know how it works, who helps there, and which answers fail. */
final readonly class TeachReport
{
    private const int MOST = 40;

    public function __construct(private TeachRules $rules, private ResultWatchReport $results) {}

    /** @return array<string, mixed> */
    public function page(): array
    {
        $counts = DB::table('teach_counts as t')->join('centres as c', 'c.id', '=', 't.for_centre_id')->where('c.status', 'active')->whereNull('c.practice_of')->where('t.reach', '<>', 'nobody')->orderBy('c.name')->orderBy('c.id')->get(['c.id', 'c.name', 't.reach', 't.courses', 't.counted_at']);
        $champions = DB::table('champion_names as n')->join('centres as c', 'c.id', '=', 'n.for_centre_id')->where('c.status', 'active')->orderBy('c.name')->orderBy('c.id')->get(['c.id', 'c.name as centre', 'n.name', 'n.since']);
        $calls = $this->calls($counts, $champions->pluck('name', 'id'));
        $at = $counts->max('counted_at');

        return [
            'counted' => is_string($at) ? Carbon::parse($at)->setTimezone(Country::zone())->format('Y-m-d H:i') : null,
            'numbers' => ['centres' => $counts->count(), 'trained' => $counts->where('reach', 'all')->count(), 'begun' => $counts->where('reach', 'some')->count(), 'champions' => $champions->count(), 'withChampion' => $counts->whereIn('id', $champions->pluck('id'))->count()],
            'courses' => $this->courses($counts), 'leastCentres' => $this->rules->number('leastCentres'), 'calls' => array_slice($calls, 0, self::MOST), 'callsMore' => max(0, count($calls) - self::MOST),
            'answers' => $this->answers(), 'enoughVotes' => $this->rules->number('enoughVotes'), 'leastPeople' => $this->rules->number('leastPeople'), 'leastPlaces' => $this->rules->number('leastPlaces'),
            'wishes' => DB::table('answer_wishes')->orderByDesc('people')->orderBy('words')->limit(12)->get(['words as name', 'people as value'])->all(),
            'champions' => $champions->take(self::MOST)->map(fn (stdClass $c): array => ['centre' => $c->centre, 'name' => $c->name, 'since' => Carbon::parse($c->since)->setTimezone(Country::zone())->toDateString()])->all(),
            'news' => DB::table('champion_news')->orderByDesc('created_at')->orderByDesc('id')->limit(5)->get(['id', 'title', 'words', 'by', 'created_at'])->map(fn (stdClass $n): array => ['id' => $n->id, 'title' => $n->title, 'words' => $n->words, 'by' => $n->by, 'day' => Carbon::parse($n->created_at)->setTimezone(Country::zone())->toDateString()])->all(),
        ];
    }

    public function news(string $title, string $words, string $key, string $by): void
    {
        DB::table('champion_news')->insertOrIgnore(['title' => $title, 'words' => $words, 'by' => $by, 'key' => $key, 'created_at' => now()]);
    }

    /**
     * @param  Collection<int, stdClass>  $counts
     * @return list<array{key: string, centres: int, all: ?int}> Null: too few centres to show it
     */
    private function courses(Collection $counts): array
    {
        $said = $counts->map(fn (stdClass $c): array => json_decode((string) $c->courses, true, flags: JSON_THROW_ON_ERROR));

        return array_map(function (array $c) use ($said): array {
            $of = $said->pluck($c['key'])->filter();

            return ['key' => $c['key'], 'centres' => $of->count(), 'all' => $of->count() < $this->rules->number('leastCentres') ? null : $of->filter(fn (string $s): bool => $s === 'all')->count()];
        }, $this->rules->courses);
    }

    /**
     * Something is missing in a centre, and the team has not learned it either: that is the first one to call.
     *
     * @param  Collection<int, stdClass>  $counts
     * @param  Collection<string, string>  $champions
     * @return list<array{id: string, name: string, reach: string, needs: list<string>, champion: ?string}>
     */
    private function calls(Collection $counts, Collection $champions): array
    {
        $reach = $counts->pluck('reach', 'id');
        $out = array_map(fn (array $h): array => ['id' => $h['id'], 'name' => $h['name'], 'reach' => (string) $reach->get($h['id'], 'nobody'), 'needs' => $h['needs'], 'champion' => $champions->get($h['id'])], $this->results->held());
        $order = ['none' => 0, 'some' => 1, 'nobody' => 2, 'all' => 3];
        usort($out, fn (array $a, array $b): int => [$order[$a['reach']], -count($a['needs']), $a['name'], $a['id']] <=> [$order[$b['reach']], -count($b['needs']), $b['name'], $b['id']]);

        return $out;
    }

    /** @return list<array{key: string, votes: ?int, yes: ?int}> Of 100. Null: too few people have said it. Who fails most stands first */
    private function answers(): array
    {
        $votes = DB::table('answer_votes')->groupBy('article')->selectRaw('article, count(*)::int as n, count(*) filter (where helped)::int as yes')->get()->keyBy('article');
        $out = array_map(function (array $a) use ($votes): array {
            $v = $votes->get($a['key']);

            return $v === null || $v->n < $this->rules->number('enoughVotes') ? ['key' => $a['key'], 'votes' => null, 'yes' => null] : ['key' => $a['key'], 'votes' => (int) $v->n, 'yes' => intdiv(100 * $v->yes, $v->n)];
        }, $this->rules->articles);
        usort($out, fn (array $a, array $b): int => [$a['yes'] ?? 101, $a['key']] <=> [$b['yes'] ?? 101, $b['key']]);

        return $out;
    }
}
