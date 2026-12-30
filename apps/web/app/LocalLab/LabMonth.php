<?php

declare(strict_types=1);

namespace App\LocalLab;

use App\Centres\Centre;
use App\Country\Country;
use App\Lab\LabPlace;
use App\Lab\LabRules;
use App\Lab\LabSample;
use App\Lab\LabTest;
use App\Lab\LabWork;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** One month of the laboratory in sums: how many of each test, where, how long it took, and why tubes came back. No patient, no colleague. */
final readonly class LabMonth
{
    public function __construct(private LabRules $rules) {}

    /** @return array<string, mixed> */
    public function page(string $month, Centre $centre): array
    {
        $country = Country::of($centre->country);
        $from = Carbon::parse("{$month}-01", $country->timezone);
        $to = $from->copy()->addMonth();
        $between = [$from->copy()->utc(), $to->copy()->utc()];
        $works = LabWork::query()->with('sample:id,centre_id,taken_at')->where('came_at', '>=', $between[0])->where('came_at', '<', $between[1])->get(['id', 'centre_id', 'sample_id', 'test_id', 'outside', 'careful', 'state', 'came_at', 'first_out_at']);
        $tests = LabTest::query()->get()->keyBy('id');
        $titles = CountryTest::query()->whereIn('id', TestLink::now()->select('country_test_id'))->pluck('title', 'id');
        $links = TestLink::now()->pluck('country_test_id', 'test_id');
        // Under one name, wherever it was done. A test with rules of its own is never named on a paper that leaves the house.
        $name = fn (LabWork $w): string => $w->careful ? 'Tests with rules of their own' : (string) ($titles[$links[$w->test_id] ?? ''] ?? $tests->get($w->test_id)->name ?? 'A test of before');
        $hours = function (Collection $of): ?int {
            $all = $of->filter(fn (LabWork $w): bool => $w->first_out_at !== null)->map(fn (LabWork $w): float => ($w->sample->taken_at ?? $w->came_at)->diffInMinutes($w->first_out_at))->sort()->values();

            return $all->isEmpty() ? null : (int) ceil($all[intdiv($all->count() - 1, 2)] / 60);
        };
        $bad = LabSample::query()->whereIn('state', ['refused', 'lost'])->where('ended_at', '>=', $between[0])->where('ended_at', '<', $between[1])->get(['id', 'centre_id', 'lab_id', 'state', 'refusal']);
        $taken = LabSample::query()->where('taken_at', '>=', $between[0])->where('taken_at', '<', $between[1])->toBase()->selectRaw('lab_id, count(*) as n')->groupBy('lab_id')->pluck('n', 'lab_id');
        $rows = array_values($works->groupBy($name)->map(fn (Collection $of, string $title): array => ['title' => $title, 'own' => $of->where('outside', false)->count(), 'outside' => $of->where('outside', true)->count(), 'out' => $of->whereNotNull('first_out_at')->count(), 'hours' => $hours($of)])->all());
        usort($rows, fn (array $a, array $b): int => [$b['own'] + $b['outside'], $a['title']] <=> [$a['own'] + $a['outside'], $b['title']]);
        $labOf = $tests->map(fn (LabTest $t): string => $t->lab_id);

        return [
            'month' => $month, 'title' => $from->format('F Y'), 'over' => $to->lte($country->today()), 'country' => $country->title, 'rows' => $rows,
            'before' => $from->copy()->subMonth()->format('Y-m'), 'after' => $to->lte($country->today()) ? $to->format('Y-m') : null,
            'numbers' => ['tests' => $works->count(), 'out' => $works->whereNotNull('first_out_at')->count(), 'hours' => $hours($works), 'tubes' => (int) $taken->sum(), 'bad' => $bad->count()],
            'labs' => array_values(LabPlace::query()->orderByDesc('own')->orderBy('name')->get()->map(fn (LabPlace $l): array => ['name' => $l->name, 'own' => $l->own, 'tubes' => (int) ($taken[$l->id] ?? 0), 'tests' => ($mine = $works->filter(fn (LabWork $w): bool => ($labOf[$w->test_id] ?? '') === $l->id))->count(), 'hours' => $hours($mine), 'bad' => $bad->where('lab_id', $l->id)->count()])->filter(fn (array $l): bool => $l['tubes'] + $l['tests'] + $l['bad'] > 0)->all()),
            'reasons' => array_values($bad->countBy(fn (LabSample $s): string => $s->state === 'lost' ? 'Not found' : $this->rules->refusals[(string) $s->refusal])->sortDesc()->map(fn (int $n, string $why): array => ['name' => $why, 'value' => $n])->all()),
            'unnamed' => $works->filter(fn (LabWork $w): bool => ! $w->careful && ! isset($links[$w->test_id]))->pluck('test_id')->unique()->count(),
        ];
    }
}
