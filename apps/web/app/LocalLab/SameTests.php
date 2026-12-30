<?php

declare(strict_types=1);

namespace App\LocalLab;

use App\Activity\ActivityLog;
use App\Care\CareBook;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Lab\LabResult;
use App\Lab\LabTest;
use App\Lab\LabWork;
use App\Patients\Patient;
use App\Refusal;
use App\Updates\Updates;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Which tests of several laboratories are the same one. It helps to find a test, and to see that it was ordered a short time ago elsewhere. Numbers are never changed or mixed. */
final readonly class SameTests
{
    public const string UPDATE = 'local-lab';

    public function __construct(private Updates $updates, private ActivityLog $log) {}

    public function on(Centre $centre): bool
    {
        return $this->updates->has(self::UPDATE, $centre);
    }

    public function link(string $testId, ?string $countryTest, Centre $centre, StaffMember $me): void
    {
        $test = LabTest::query()->findOrFail($testId);
        DB::transaction(function () use ($test, $countryTest, $centre, $me): void {
            DB::select('select pg_advisory_xact_lock(hashtextextended(?, 0))', ["test-links:{$centre->id}"]);
            $now = TestLink::now()->where('test_id', $test->id)->first();
            $now?->country_test_id === $countryTest && throw new Refusal('It stands so already.');
            $to = $countryTest === null ? null : CountryTest::inUse($centre->country)->findOrFail($countryTest);
            // Two tests of the same laboratory are two tests, whatever they are called.
            $to !== null && ($other = LabTest::query()->where('lab_id', $test->lab_id)->where('active', true)->whereKeyNot($test->id)->whereIn('id', TestLink::now()->where('country_test_id', $to->id)->select('test_id'))->first()) !== null && throw new Refusal("{$other->name} of the same laboratory is {$to->title} already. Look at the handbook again.");
            $now?->update(['off_at' => now(), 'off_by' => $me->id]);
            $to === null || TestLink::create(['test_id' => $test->id, 'country_test_id' => $to->id, 'made_by' => $me->id]);
            $this->log->centre($me, 'locallab.linked', ['test' => $test->name, 'title' => $to->title ?? 'nothing']);
        });
    }

    /** @return array<string, list<string>> By test: all names under which somebody may look for it */
    public function names(Centre $centre): array
    {
        if (! $this->on($centre)) {
            return [];
        }

        $tests = CountryTest::inUse($centre->country)->get()->keyBy('id');

        return TestLink::now()->whereIn('country_test_id', $tests->modelKeys())->get()->mapWithKeys(fn (TestLink $l): array => [$l->test_id => [$tests[$l->country_test_id]->title, ...$tests[$l->country_test_id]->names]])->all();
    }

    /**
     * @param  list<string>  $ids
     * @return array<string, list<string>> By test: the same test at other laboratories
     */
    public function twins(array $ids, Centre $centre): array
    {
        if (! $this->on($centre)) {
            return [];
        }

        $links = TestLink::now()->whereIn('country_test_id', TestLink::now()->whereIn('test_id', $ids)->select('country_test_id'))->get();
        $of = $links->pluck('country_test_id', 'test_id');

        return collect($ids)->filter(fn (string $id): bool => $of->has($id))->mapWithKeys(fn (string $id): array => [$id => array_values($links->where('country_test_id', $of[$id])->pluck('test_id')->reject(fn (string $t): bool => $t === $id)->all())])->filter()->all();
    }

    /**
     * Results of the same test from more than one laboratory, side by side. Each with its own unit and range.
     *
     * @return list<array{title: string, units: bool, rows: list<array{id: string, day: string, lab: string, values: list<array{name: string, value: string, unit: string, low: string, high: string, flag: string}>}>}>
     */
    public function beside(Patient $patient, Centre $centre): array
    {
        if (! $this->on($centre)) {
            return [];
        }

        $links = TestLink::now()->pluck('country_test_id', 'test_id');
        $works = $links->isEmpty() ? collect() : LabWork::query()->with('sample')->whereIn('patient_id', CareBook::files($patient))->whereIn('test_id', $links->keys()->all())->where('state', 'out')->whereNotNull('released_id')->latest('released_at')->limit(200)->get();
        $labs = LabTest::query()->with('lab')->whereKey($works->pluck('test_id')->unique()->all())->get()->mapWithKeys(fn (LabTest $t): array => [$t->id => $t->lab->name]);
        $results = LabResult::query()->whereKey($works->pluck('released_id')->all())->get()->keyBy('id');
        $titles = CountryTest::query()->whereKey($links->unique()->values()->all())->pluck('title', 'id');
        $zone = Country::of($centre->country)->timezone;

        return array_values($works->groupBy(fn (LabWork $w): string => $links[$w->test_id])->filter(fn (Collection $of): bool => $of->pluck('test_id')->unique()->count() > 1)->map(function (Collection $of, string $id) use ($titles, $labs, $results, $zone): array {
            $rows = array_values($of->take(10)->map(fn (LabWork $w): array => [
                'id' => $w->id, 'day' => ($w->sample->taken_at ?? $w->came_at)->copy()->setTimezone($zone)->toDateString(), 'lab' => (string) $labs[$w->test_id],
                'values' => array_map(fn (array $v): array => array_intersect_key($v, array_flip(['name', 'value', 'unit', 'low', 'high', 'flag'])), $results[(string) $w->released_id]->values),
            ])->all());
            usort($rows, fn (array $a, array $b): int => strcmp($b['day'], $a['day']));
            $units = [];

            foreach ($rows as $r) {
                foreach ($r['values'] as $v) {
                    $units[TestNames::plain($v['name'])][mb_strtolower($v['unit'])] = true;
                }
            }

            return ['title' => (string) $titles[$id], 'units' => array_any($units, fn (array $u): bool => count($u) > 1), 'rows' => $rows];
        })->all());
    }
}
