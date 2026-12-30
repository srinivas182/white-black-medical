<?php

declare(strict_types=1);

namespace App\HospitalReports;

use App\Country\Country;
use App\Patients\Patient;
use App\Quality\Infection;
use App\Wards\Bed;
use App\Wards\BedTime;
use App\Wards\Stay;
use App\Wards\StayPlan;
use Illuminate\Support\Carbon;

/** Adds up beds, waits and infections, by ward and for all. Runs inside the centre. What it gives back holds people, so only HospitalReport and HospitalMonths use it. */
final readonly class HospitalCounter
{
    /** The whole hospital. */
    public const string ALL = '';

    public function __construct(private HospitalLimits $limits) {}

    /**
     * @param  array{string, string}  $days  First and last day, both count
     * @return array{groups: array<string, Group>, unknown: int, outside: int} Infections whose place nobody knows, and those of people who lay in no bed
     */
    public function count(array $days, Country $country): array
    {
        $zone = $country->timezone;
        [$from, $end] = [Carbon::parse($days[0], $zone)->utc(), Carbon::parse($days[1], $zone)->addDay()->utc()];
        $local = fn (Carbon $at): string => $at->copy()->setTimezone($zone)->toDateString();
        $wards = Bed::query()->toBase()->pluck('ward_id', 'id');
        $times = BedTime::query()->where('from_at', '<', $end)->where(fn ($q) => $q->whereNull('until_at')->orWhere('until_at', '>=', $from))->orderBy('from_at')->orderBy('id')->get(['id', 'stay_id', 'patient_id', 'bed_id', 'from_at', 'until_at']);
        $stays = Stay::query()->whereIn('id', $times->pluck('stay_id')->unique())->where(fn ($q) => $q->whereNull('way')->orWhere('way', '<>', 'mistake'))->get(['id', 'patient_id', 'state', 'way', 'asked_at', 'in_at', 'ready_at', 'ended_at'])->keyBy('id');
        $planned = StayPlan::query()->toBase()->whereIn('stay_id', $stays->keys())->pluck('id', 'stay_id');
        $groups = [self::ALL => new Group];
        $of = function (string $ward) use (&$groups): Group {
            return $groups[$ward] ??= new Group;
        };
        /** @var array<string, string> $first */
        $first = [];
        /** @var array<string, string> $last */
        $last = [];
        /** @var array<string, list<array{string, string, string}>> $lay Who lay where, from which day until which day */
        $lay = [];

        foreach ($times as $t) {
            $stay = $stays->get($t->stay_id);

            if ($stay === null) {
                continue;
            }

            $ward = (string) $wards[$t->bed_id];
            $until = $t->until_at ?? now();
            [$a, $b] = [$local($t->from_at), $local($until)];
            $first[$stay->id] ??= $ward;
            $last[$stay->id] = $ward;
            $lay[$t->patient_id][] = [$ward, $a, $b];
            // The night belongs to the day on which it begins.
            $nights = $this->days(max($a, $days[0]), min($b, Carbon::parse($days[1])->addDay()->toDateString()));

            foreach ([$groups[self::ALL], $of($ward)] as $g) {
                $g->people[$t->patient_id] = true;
                $planned->has($stay->id) || $g->unplanned[$t->patient_id] = true;
                $g->nights += $nights;
            }

            if ($stay->ended_at !== null && $stay->ended_at >= $from && $stay->ended_at < $end) {
                $of($ward)->stays[$stay->id] = ($of($ward)->stays[$stay->id] ?? 0) + $this->days($a, $b);
            }
        }

        foreach ($stays as $s) {
            $here = fn (?Carbon $at): bool => $at !== null && $at >= $from && $at < $end;

            if ($s->in_at !== null && $here($s->in_at)) {
                $minutes = max(0, (int) $s->asked_at->diffInMinutes($s->in_at));
                [$groups[self::ALL]->bed[], $of($first[$s->id])->bed[]] = [$minutes, $minutes];
            }

            if ($s->ended_at !== null && $here($s->ended_at)) {
                $groups[self::ALL]->stays[$s->id] = $this->days($local($s->in_at ?? $s->asked_at), $local($s->ended_at));

                if ($s->ready_at !== null && in_array($s->way, ['home', 'elsewhere'], true)) {
                    $minutes = max(0, (int) $s->ready_at->diffInMinutes($s->ended_at));
                    [$groups[self::ALL]->going[], $of($last[$s->id])->going[]] = [$minutes, $minutes];
                }
            }
        }

        foreach (WardNight::query()->whereBetween('day', $days)->get(['ward_id', 'day', 'beds', 'shut', 'taken']) as $n) {
            foreach ([$groups[self::ALL], $of($n->ward_id)] as $g) {
                // Somebody can lie in a bed that was closed after the night.
                $g->offered += max($n->taken, $n->beds - $n->shut);
                $g->taken += $n->taken;
                $g->days[$n->day] = true;
            }
        }

        $unknown = $outside = 0;

        foreach (Infection::query()->whereNotNull('patient_id')->where('wrong', false)->where('from', '<>', 'outside')->whereBetween('began_on', $days)->get(['id', 'patient_id', 'began_on', 'from']) as $i) {
            if ($i->from === 'unknown') {
                $unknown++;

                continue;
            }

            // On a day with two wards the first one: it came from there more likely than from the new one.
            $where = array_find($lay[(string) $i->patient_id] ?? [], fn (array $l): bool => $l[1] <= $i->began_on && $l[2] >= $i->began_on);

            if ($where === null) {
                $outside++;

                continue;
            }

            $groups[self::ALL]->infections++;
            $of($where[0])->infections++;
        }

        return ['groups' => $groups, 'unknown' => $unknown, 'outside' => $outside];
    }

    /**
     * The day of birth is locked, so it is opened here for a moment.
     *
     * @param  array<string, true>  $people
     * @return array<string, true>
     */
    public function older(array $people, string $on): array
    {
        $old = [];
        $born = Carbon::parse($on)->subYears($this->limits->older)->toDateString();

        foreach (array_chunk(array_keys($people), 1000) as $some) {
            foreach (Patient::query()->withoutGlobalScope('real')->whereIn('id', $some)->get(['id', 'centre_id', 'birth_date']) as $p) {
                $p->birth_date <= $born && $old[$p->id] = true;
            }
        }

        return $old;
    }

    private function days(string $from, string $until): int
    {
        return $until <= $from ? 0 : (int) Carbon::parse($from)->diffInDays(Carbon::parse($until));
    }
}
