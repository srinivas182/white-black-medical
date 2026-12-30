<?php

declare(strict_types=1);

namespace App\HospitalReports;

use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Reports\ReportRules;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Beds and waits of many hospitals together, for the data analyst of HQ. Only hospitals whose owner said yes to exactly this.
 * A month needs five hospitals, and none of them may be most of it. Then the numbers of the single hospitals are deleted.
 */
final readonly class HospitalMonths
{
    private const array NUMBERS = ['nights', 'taken', 'people', 'stays', 'stayed', 'waited', 'minutes', 'unplanned', 'older'];

    public function __construct(private ReportRules $rules, private HospitalCounter $counter, private HospitalReport $report) {}

    /** A no deletes what lies ready. */
    public function agree(Centre $centre, bool $yes, StaffMember $owner): void
    {
        $centre->forceFill(['hospital_counted_since' => $yes ? now() : null, 'hospital_counted_by' => $yes ? $owner->id : null])->save();
        $yes || DB::table('hospital_sums')->where('for_centre_id', $centre->id)->delete();
    }

    /** Inside the centre, each night. Only months that began after the yes. */
    public function centre(Centre $centre): int
    {
        if ($centre->hospital_counted_since === null || ! $this->report->on($centre)) {
            return 0;
        }

        $country = Country::of($centre->country);
        $month = $country->today()->startOfMonth()->subMonthNoOverflow();

        if ($month->lt($centre->hospital_counted_since->copy()->setTimezone($country->timezone)->startOfDay()) || DB::table('hospital_trends')->where('month', $month->toDateString())->exists()) {
            return 0;
        }

        $days = [$month->toDateString(), $month->copy()->endOfMonth()->toDateString()];
        $g = $this->counter->count($days, $country)['groups'][HospitalCounter::ALL];
        DB::table('hospital_sums')->where(['for_centre_id' => $centre->id, 'month' => $days[0]])->delete();

        if (count($g->people) < $this->rules->number('safe')) {
            return 0;
        }

        // Half of the nights would make every comparison wrong.
        $whole = count($g->days) === $month->daysInMonth;
        $waits = count($g->bed) >= $this->rules->number('safe');
        DB::table('hospital_sums')->insert([
            'for_centre_id' => $centre->id, 'month' => $days[0], 'nights' => $whole ? $g->offered : 0, 'taken' => $whole ? $g->taken : 0, 'people' => count($g->people), 'stays' => $this->least(count($g->stays)), 'stayed' => count($g->stays) < $this->rules->number('safe') ? 0 : array_sum($g->stays),
            'waited' => $waits ? count($g->bed) : 0, 'minutes' => $waits ? (int) round((float) (new Collection($g->bed))->median()) * count($g->bed) : 0,
            'unplanned' => $this->least(count($g->unplanned)), 'older' => $this->least(count($this->counter->older($g->people, $days[1]))),
            'few' => $this->report->writes($centre) ? $this->counter->count([$month->copy()->subMonths(11)->toDateString(), $days[1]], $country)['groups'][HospitalCounter::ALL]->infections < $this->rules->number('safe') : null, 'made_at' => now(),
        ]);

        return 1;
    }

    /** From the third day of a month on, when every hospital had two nights. */
    public function close(): int
    {
        $today = Country::of(config()->string('platform.country'))->today();
        $done = 0;

        if ($today->day < 3) {
            return 0;
        }

        foreach (DB::table('hospital_sums')->where('month', '<', $today->copy()->startOfMonth()->toDateString())->distinct()->orderBy('month')->pluck('month') as $month) {
            DB::transaction(function () use ($month, &$done): void {
                DB::select("select pg_advisory_xact_lock(hashtext('hospital-trends'))");

                if (DB::table('hospital_trends')->where('month', $month)->doesntExist()) {
                    DB::table('hospital_trends')->insert($this->together((string) $month));
                    $done++;
                }

                DB::table('hospital_sums')->where('month', $month)->delete();
            });
        }

        return $done;
    }

    /** @return array<string, mixed> For HQ. No hospital can be chosen, on purpose */
    public function page(): array
    {
        $rows = DB::table('hospital_trends')->orderByDesc('month')->limit(12)->get()->reverse()->values();
        $months = $rows->filter(fn (\stdClass $r): bool => (int) $r->hospitals > 0)->map(self::line(...))->values()->all();
        $hospitals = Centre::query()->where('status', 'active')->whereNotNull('hospital_counted_since')->count();

        return ['taking' => $hospitals, 'least' => $this->rules->number('hqCentres'), 'most' => $this->rules->number('hqMostOfOne'), 'safe' => $this->rules->number('safe'), 'round' => $this->rules->number('hqRound'), 'months' => $months, 'shut' => $rows->count() - count($months)];
    }

    /** @return ?array<string, mixed> What a hospital that takes part gets back */
    public function others(): ?array
    {
        $r = DB::table('hospital_trends')->where('hospitals', '>', 0)->orderByDesc('month')->first();

        return $r === null ? null : self::line($r);
    }

    /** @return array{month: string, hospitals: int, beds: ?int, stay: ?float, bed: ?int, unplanned: ?int, older: ?int, few: ?int, writes: ?int} */
    private static function line(\stdClass $r): array
    {
        $by = fn (?int $a, ?int $b, int $times = 1): ?float => $a === null || $b === null || $b === 0 ? null : $times * $a / $b;
        $share = fn (?float $v): ?int => $v === null ? null : (int) round($v);
        $stay = $by($r->stayed, $r->stays);

        return ['month' => Carbon::parse($r->month)->format('M Y'), 'hospitals' => (int) $r->hospitals, 'beds' => $share($by($r->taken, $r->nights, 100)), 'stay' => $stay === null ? null : round($stay, 1), 'bed' => $share($by($r->minutes, $r->waited)), 'unplanned' => $share($by($r->unplanned, $r->people, 100)), 'older' => $share($by($r->older, $r->people, 100)), 'few' => $r->few, 'writes' => $r->writes];
    }

    /** One to nine people leave the hospital only as "some". */
    private function least(int $many): int
    {
        return $many > 0 && $many < $this->rules->number('safe') ? 5 : $many;
    }

    /** @return array<string, mixed> */
    private function together(string $month): array
    {
        $rows = DB::table('hospital_sums')->where('month', $month)->get();
        // Enough hospitals, and none of them most of it. Else the number would tell about one.
        $open = fn (string $by): bool => $rows->where($by, '>', 0)->count() >= $this->rules->number('hqCentres') && (int) $rows->max($by) * 100 <= (int) $rows->sum($by) * $this->rules->number('hqMostOfOne');
        $line = ['month' => $month, 'hospitals' => 0, ...array_fill_keys(self::NUMBERS, null), 'few' => null, 'writes' => null, 'made_at' => now()];

        if (! $open('people')) {
            return $line;
        }

        $line['hospitals'] = $rows->count();
        $to = $this->rules->number('hqRound');
        $sum = fn (string $c): int => (int) round((int) $rows->sum($c) / $to) * $to;

        foreach (['people' => ['people', 'unplanned', 'older'], 'nights' => ['nights', 'taken'], 'stays' => ['stays', 'stayed'], 'waited' => ['waited', 'minutes']] as $by => $columns) {
            foreach ($open($by) ? $columns : [] as $c) {
                $line[$c] = $sum($c);
            }
        }

        $writes = $rows->whereNotNull('few');
        $few = $writes->where('few', true)->count();
        $enough = fn (int $n): bool => $n === 0 || $n >= $this->rules->number('hqCentres');

        // Both sides need enough hospitals, or nobody.
        if ($writes->count() >= $this->rules->number('hqCentres') && $enough($few) && $enough($writes->count() - $few) && $enough($rows->count() - $writes->count())) {
            [$line['few'], $line['writes']] = [$few, $writes->count()];
        }

        return $line;
    }
}
