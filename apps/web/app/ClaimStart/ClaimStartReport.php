<?php

declare(strict_types=1);

namespace App\ClaimStart;

use App\Centres\Centre;
use App\Country\Country;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use stdClass;

/** The page Claims live of HQ, and what a centre reads about its own start. */
final readonly class ClaimStartReport
{
    private const int MOST = 60;

    public function __construct(private ClaimStartRules $rules, private ClaimWatch $watch) {}

    /** @return array<string, mixed> */
    public function page(bool $decides): array
    {
        $at = $this->watch->countedAt();
        $night = DB::table('claim_nights')->orderByDesc('day')->first();
        $rows = $this->rows();
        $open = $rows->where('state', 'open');
        $sum = fn (string $what): int => (int) $open->sum(fn (array $r): int => (int) ($r['numbers'][$what] ?? 0));

        return [
            'counted' => $at?->setTimezone(Country::zone())->format('Y-m-d H:i'), 'decides' => $decides, 'stops' => $this->watch->stops(), 'looks' => $this->watch->looks(), 'most' => $this->watch->most(), 'aim' => $this->rules->number('aim'), 'days' => $this->rules->number('days'), 'leastCentres' => $this->rules->number('leastCentres'),
            'numbers' => ['open' => $open->count(), 'ready' => $rows->where('state', 'ready')->count(), 'known' => $sum('known'), 'paid' => $sum('paid'), 'waits' => $sum('waits'), 'lost' => $sum('lost')],
            'rows' => array_values($rows->take(self::MOST)->all()), 'more' => max(0, $rows->count() - self::MOST), 'schemes' => $this->schemes($night), 'weeks' => $this->weeks($night),
        ];
    }

    /** @return ?array{open: bool, needs: list<string>} For the page of the link. Null: it runs with the test switch only, or everything goes on already */
    public function own(Centre $centre): ?array
    {
        if (ClaimOpen::now($centre->id)?->open === true) {
            return null;
        }

        return ['open' => false, 'needs' => app(ClaimNeeds::class)->of($centre)['needs']];
    }

    /** @return Collection<int, covariant array<string, mixed>> Open ones first, then who can begin */
    private function rows(): Collection
    {
        $last = ClaimOpen::query()->whereIn('id', ClaimOpen::query()->groupBy('for_centre_id')->selectRaw('max(id)'))->get()->keyBy('for_centre_id');
        $order = ['open' => 0, 'ready' => 1, 'stopped' => 2, 'missing' => 3];

        return DB::table('claim_needs as n')->join('centres as c', 'c.id', '=', 'n.for_centre_id')->where('c.status', 'active')->whereNull('c.practice_of')->get(['c.id', 'c.name', 'n.needs', 'n.numbers'])->map(function (stdClass $r) use ($last): array {
            /** @var list<string> $needs */
            $needs = json_decode((string) $r->needs, true, flags: JSON_THROW_ON_ERROR);
            $line = $last->get($r->id);
            $hard = array_filter($needs, fn (string $n): bool => $this->rules->needs[$n]['hard'] ?? false);
            $state = $line?->open === true ? 'open' : ($line !== null ? 'stopped' : ($hard === [] ? 'ready' : 'missing'));

            return [
                'id' => (string) $r->id, 'name' => (string) $r->name, 'state' => $state, 'needs' => $needs,
                // Before the centre has agreed, HQ sees only what is missing.
                'numbers' => $state === 'open' ? json_decode((string) $r->numbers, true, flags: JSON_THROW_ON_ERROR) : [],
                'agreed' => $line->agreed ?? '', 'words' => $line->words ?? '', 'by' => $line->by ?? '', 'day' => $line?->created_at->copy()->setTimezone(Country::zone())->toDateString(),
            ];
        })->sortBy(fn (array $r): array => [$order[$r['state']], count($r['needs']), $r['name'], $r['id']])->values();
    }

    /** @return array{rows: list<array{name: string, of: int, paid: int, waits: int}>, hidden: int} */
    private function schemes(?stdClass $night): array
    {
        /** @var array<string, array{centres: int, of: int, paid: int, waits: int}> $all */
        $all = $night === null ? [] : json_decode((string) $night->schemes, true, flags: JSON_THROW_ON_ERROR);
        $shown = array_filter($all, fn (array $s): bool => $s['centres'] >= $this->rules->number('leastCentres'));
        uasort($shown, fn (array $a, array $b): int => $b['of'] <=> $a['of']);

        return ['rows' => array_map(fn (string|int $name): array => ['name' => (string) $name, 'of' => $shown[$name]['of'], 'paid' => $shown[$name]['paid'], 'waits' => $shown[$name]['waits']], array_keys($shown)), 'hidden' => count($all) - count($shown)];
    }

    /** @return array{labels: list<string>, paid: list<int>, back: list<int>, hidden: int} */
    private function weeks(?stdClass $night): array
    {
        /** @var array<string, array{centres: int, known: int, paid: int}> $all */
        $all = $night === null ? [] : json_decode((string) $night->weeks, true, flags: JSON_THROW_ON_ERROR);
        $from = Carbon::now(Country::zone())->startOfWeek()->subWeeks($this->rules->number('weeks') - 1);
        $weeks = array_map(fn (int $i): Carbon => $from->copy()->addWeeks($i), range(0, $this->rules->number('weeks') - 1));
        $seen = array_filter($all, fn (array $w): bool => $w['centres'] >= $this->rules->number('leastCentres'));
        $of = fn (Carbon $w): array => $seen[$w->toDateString()] ?? ['known' => 0, 'paid' => 0];

        return ['labels' => array_map(fn (Carbon $w): string => $w->format('j M'), $weeks), 'paid' => array_map(fn (Carbon $w): int => $of($w)['paid'], $weeks), 'back' => array_map(fn (Carbon $w): int => $of($w)['known'] - $of($w)['paid'], $weeks), 'hidden' => count($all) - count($seen)];
    }
}
