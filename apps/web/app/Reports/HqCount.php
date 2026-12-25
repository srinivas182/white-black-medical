<?php

declare(strict_types=1);

namespace App\Reports;

use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use Illuminate\Support\Facades\DB;

/**
 * Numbers for HQ, only of centres whose owner said yes. A centre counts itself and hands over groups that are large enough.
 * Once a month they are added up over all centres, written for good, and the numbers of the single centres are deleted.
 */
final readonly class HqCount
{
    private const array COLUMNS = ['people', 'visits', 'missed', 'waited', 'minutes'];

    public function __construct(private ReportRules $rules, private Counter $counter) {}

    /** The yes or no of the owner. A no deletes what lies ready. Months that were added up have no centre in them any more. */
    public function agree(Centre $centre, bool $yes, StaffMember $owner): void
    {
        $centre->forceFill(['counted_since' => $yes ? now() : null, 'counted_by' => $yes ? $owner->id : null])->save();
        $yes || DB::table('hq_sums')->where('for_centre_id', $centre->id)->delete();
    }

    /** Inside the centre, each night. Counts only months that began after the yes: half a month would make every comparison wrong. */
    public function centre(Centre $centre): int
    {
        if ($centre->counted_since === null) {
            return 0;
        }

        $country = Country::of($centre->country);
        $yesterday = $country->today()->subDay();
        $since = $centre->counted_since->copy()->setTimezone($country->timezone)->startOfDay();
        $lines = 0;

        foreach ([$yesterday->copy()->startOfMonth()->subMonthNoOverflow(), $yesterday->copy()->startOfMonth()] as $month) {
            if ($month->lt($since) || DB::table('hq_trends')->where('month', $month->toDateString())->exists()) {
                continue;
            }

            $days = [$month->toDateString(), min($month->copy()->endOfMonth()->toDateString(), $yesterday->toDateString())];
            DB::table('hq_sums')->where(['for_centre_id' => $centre->id, 'month' => $month->toDateString()])->delete();

            foreach (['all' => 'month', 'age' => 'age', 'weekday' => 'weekday'] as $cut => $split) {
                foreach ($this->month($split, $days, $country) as $part => $row) {
                    DB::table('hq_sums')->insert(['for_centre_id' => $centre->id, 'month' => $month->toDateString(), 'cut' => $cut, 'part' => $cut === 'all' ? '' : (string) $part, ...$row, 'made_at' => now()]);
                    $lines++;
                }
            }
        }

        return $lines;
    }

    /**
     * @param  array{string, string}  $days
     * @return array<string, array<string, int>>
     */
    private function month(string $split, array $days, Country $country): array
    {
        $count = fn (string $measure): array => $this->counter->parts(Question::from(['measure' => $measure, 'split' => $split, 'period' => $split === 'month' ? 'quarter' : 'month'], $this->rules), $days, $country);
        [$visits, $missed, $wait] = [$count('visits'), $count('missed'), $split === 'age' ? [] : $count('wait')];
        $this->counter->forget();
        $rows = [];

        foreach ($visits as $part => $v) {
            // Too few: they never leave the centre.
            if (count($v->people) >= $this->rules->number('safe')) {
                $rows[$part] = ['people' => count($v->people), 'visits' => $v->count, 'missed' => ($missed[$part] ?? new Part)->count, 'waited' => ($wait[$part] ?? new Part)->count, 'minutes' => ($wait[$part] ?? new Part)->sum];
            }
        }

        return $rows;
    }

    /** From the third day of a month on, when every centre had two nights. Returns how many months were written. */
    public function close(): int
    {
        $today = Country::of(config()->string('platform.country'))->today();

        if ($today->day < 3) {
            return 0;
        }

        $done = 0;

        foreach (DB::table('hq_sums')->where('month', '<', $today->copy()->startOfMonth()->toDateString())->distinct()->orderBy('month')->pluck('month') as $month) {
            DB::transaction(function () use ($month, &$done): void {
                DB::select("select pg_advisory_xact_lock(hashtext('hq-trends'))");

                if (DB::table('hq_trends')->where('month', $month)->doesntExist()) {
                    DB::table('hq_trends')->insert($this->together((string) $month));
                    $done++;
                }

                DB::table('hq_sums')->where('month', $month)->delete();
            });
        }

        return $done;
    }

    /** @return list<array<string, mixed>> */
    private function together(string $month): array
    {
        $rows = [];

        foreach (DB::table('hq_sums')->where('month', $month)->selectRaw('cut, part, count(*) as centres, max(visits) as largest, '.implode(', ', array_map(fn (string $c): string => "sum({$c}) as {$c}", self::COLUMNS)))->groupBy('cut', 'part')->orderBy('cut')->orderBy('part')->get() as $r) {
            // Enough centres, and none of them is most of it. Else the number would tell about one centre.
            $open = (int) $r->centres >= $this->rules->number('hqCentres') && (int) $r->largest * 100 <= (int) $r->visits * $this->rules->number('hqMostOfOne');
            $rows[] = ['month' => $month, 'cut' => $r->cut, 'part' => $r->part, 'centres' => (int) $r->centres, 'made_at' => now(), 'size' => (int) $r->visits, 'open' => $open] + array_map(fn (string $c): int => (int) $r->{$c}, array_combine(self::COLUMNS, self::COLUMNS));
        }

        foreach (['age', 'weekday'] as $cut) {
            $mine = array_filter($rows, fn (array $r): bool => $r['cut'] === $cut);
            $shut = array_filter($mine, fn (array $r): bool => ! $r['open']);

            // One closed group could be worked out from the sum, so the smallest open one is closed too.
            if (count($shut) === 1 && count($mine) > 1) {
                $sizes = array_map(fn (array $r): int => $r['size'], array_diff_key($mine, $shut));
                asort($sizes);
                $least = array_key_first($sizes);
                $rows = array_map(fn (array $r, int $i): array => $i === $least ? [...$r, 'open' => false] : $r, $rows, array_keys($rows));
            }
        }

        $to = $this->rules->number('hqRound');

        return array_map(function (array $r) use ($to): array {
            $wait = $r['waited'] === 0 ? 0 : (int) round($r['minutes'] / $r['waited']);

            foreach (self::COLUMNS as $c) {
                $r[$c] = $r['open'] ? (int) round($r[$c] / $to) * $to : null;
            }

            // Minutes are kept as the average times the rounded visits, so rounding does not change the waiting time.
            $r['minutes'] = $r['open'] ? $wait * (int) $r['waited'] : null;
            // How many centres are in a closed group stays closed too.
            $r['centres'] = $r['open'] ? $r['centres'] : 0;

            return array_diff_key($r, ['open' => 0, 'size' => 0]);
        }, $rows);
    }
}
