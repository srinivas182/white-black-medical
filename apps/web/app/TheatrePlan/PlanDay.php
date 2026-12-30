<?php

declare(strict_types=1);

namespace App\TheatrePlan;

use App\Access\Ability;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Staff\HandOver;
use App\Theatre\TheatreCase;
use App\TheatreCount\CountRules;
use App\TheatreStock\TheatreTime;
use App\Wards\Stay;
use App\Wards\WardGate;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * One day of the theatre: rooms, times, teams, and what does not fit.
 *
 * @phpstan-import-type Block from PlanClash
 * @phpstan-import-type Clash from PlanClash
 */
final readonly class PlanDay
{
    public function __construct(private HandOver $away, private WardGate $gate, private CountRules $rules) {}

    /**
     * Everything that can meet something in this time.
     *
     * @return array<string, Block>
     */
    public function blocks(Carbon $from, Carbon $till): array
    {
        $slots = TheatreSlot::query()->with(['case.patient', 'case.arrival'])->whereNull('off_at')->where('from_at', '<', $till->copy()->addDay())->where('till_at', '>', $from->copy()->subDay())->whereIn('case_id', TheatreCase::query()->whereNull('off_at')->select('id'))->orderBy('from_at')->orderBy('id')->get();
        $out = $this->times($slots->pluck('case_id')->all());

        return $slots->mapWithKeys(fn (TheatreSlot $s): array => [$s->case_id => $this->block($s, $s->case, $out[$s->case_id]['out'] ?? $s->case->closed_at, $out[$s->case_id]['room'] ?? null)])->all();
    }

    /** @return Block */
    public function block(TheatreSlot $s, TheatreCase $c, ?Carbon $over, ?Carbon $since = null): array
    {
        // Whoever is out earlier makes room earlier.
        $till = $over !== null ? min($over->getTimestamp(), $s->till_at->getTimestamp()) : $s->till_at->getTimestamp();
        // Whoever is still in there takes the room, whatever the plan says.
        $since !== null && $over === null && $till = max($till, now()->getTimestamp());

        return ['case' => $c->id, 'name' => $c->name(), 'room' => $s->room_id, 'people' => array_values(array_unique([$c->surgeon_id, ...$s->team])), 'tools' => $s->tools, 'from' => min($s->from_at->getTimestamp(), $since?->getTimestamp() ?? PHP_INT_MAX, $till), 'till' => $till];
    }

    /**
     * @param  Block  $a
     * @param  array<string, Block>  $all
     * @return list<Clash>
     */
    public function clashes(array $a, array $all, Country $country): array
    {
        $day = fn (int $t): string => Carbon::createFromTimestamp($t, $country->timezone)->toDateString();

        return PlanClash::of($a, $all, TheatrePlace::query()->pluck('minutes', 'id')->map(fn (int $m): int => $m * 60)->all(), $this->away->awayBetween($day($a['from']), $day($a['till'] - 1)));
    }

    /**
     * @param  Clash  $c
     * @param  array<string, Block>  $all
     * @param  Collection<array-key, mixed>  $names  Of people, rooms and tools
     */
    public function words(array $c, array $all, Collection $names, Country $country, bool $named = true): string
    {
        $what = (string) $names->get($c['what']);
        $b = $c['with'] === null ? null : ($all[$c['with']] ?? null);
        $clock = fn (int $t): string => Carbon::createFromTimestamp($t, $country->timezone)->format('H:i');
        $with = $b === null ? '' : ($named ? $b['name'] : 'another patient').", {$clock($b['from'])} to {$clock($b['till'])}";

        return match ($c['kind']) {
            'away' => "{$what} is away on this day", 'room' => "{$what} is taken: {$with}", 'person' => "{$what} is with {$with}", 'tool' => "{$what} is needed for {$with}",
        };
    }

    /** @return Collection<array-key, mixed> */
    public function names(): Collection
    {
        return StaffMember::query()->get()->pluck('name', 'id')->toBase()->union(TheatrePlace::query()->pluck('name', 'id'));
    }

    /** @return array<string, mixed> */
    public function page(string $day, Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $from = Carbon::parse($day, $country->timezone);
        [$start, $end] = [$from->copy()->utc(), $from->copy()->addDay()->utc()];
        $all = $this->blocks($start, $end);
        $names = $this->names();
        $cases = TheatreCase::query()->with(['patient', 'arrival'])->whereNull('off_at')->where(fn ($q) => $q->whereIn('id', array_keys($all))->orWhere(fn ($w) => $w->whereNull('closed_at')->whereNotIn('id', TheatreSlot::query()->whereNull('off_at')->select('case_id'))))->orderBy('day')->orderByRaw('at is null')->orderBy('at')->orderBy('id')->limit($this->rules->number('mostRows'))->get()->keyBy('id');
        $slots = TheatreSlot::query()->whereNull('off_at')->whereIn('case_id', array_keys($all))->get()->keyBy('case_id');
        $times = $this->times($cases->modelKeys());
        $wards = Stay::query()->whereIn('state', ['asked', 'in'])->whereIn('patient_id', $cases->pluck('patient_id')->filter())->pluck('ward_id', 'patient_id');
        $shows = fn (TheatreCase $c): bool => $this->gate->shows($centre, $me, $wards->get($c->patient_id ?? ''));
        $rows = [];

        foreach ($slots->sortBy('from_at') as $s) {
            $c = $cases->get($s->case_id);

            if ($c === null || $s->from_at->gte($end) || $s->till_at->lte($start)) {
                continue;
            }

            $t = $times[$c->id] ?? [];
            $over = isset($t['out']) || $c->closed_at !== null;
            $open = $shows($c);
            $rows[] = ['id' => $c->id, 'slot' => $s->id, 'open' => $open, 'name' => $open ? $c->name() : 'Another patient', 'what' => $open ? $c->what : '', 'side' => $c->side, 'urgent' => $c->urgent !== null, 'room' => $s->room_id, 'from' => $this->time($s->from_at, $country), 'till' => $this->time($s->till_at, $country), 'surgeon' => (string) $names->get($c->surgeon_id), 'team' => $s->team, 'tools' => $s->tools, 'anyway' => $open ? $s->anyway : null, 'by' => (string) $names->get($s->made_by),
                'began' => isset($t['room']) ? $this->time($t['room'], $country) : null, 'ended' => isset($t['out']) ? $this->time($t['out'], $country) : null,
                'state' => match (true) {
                    $over => 'out', isset($t['room']) => $s->till_at->isPast() ? 'over' : 'in', $s->from_at->isPast() => 'late', default => 'planned',
                }, 'clashes' => $over ? [] : array_map(fn (array $x): string => $this->words($x, $all, $names, $country, ! isset($all[$x['with'] ?? '']) || ($cases->has((string) $x['with']) && $shows($cases->firstOrFail('id', $x['with'])))), $this->clashes($all[$c->id], $all, $country))];
        }

        $places = TheatrePlace::query()->whereNull('off_at')->orderBy('name')->get();
        $staff = StaffMember::query()->where('status', 'active')->get()->filter(fn (StaffMember $m): bool => $m->may(Ability::CheckTheatre))->sortBy('name');
        $away = $this->away->awayBetween($day, $day);

        return ['day' => $day, 'today' => $country->today()->toDateString(), 'now' => $this->time(now(), $country), 'can' => ['plan' => $me->may(Ability::PlanTheatre), 'places' => $me->may(Ability::SetUpTheatre)], 'rows' => $rows,
            'waits' => array_values($cases->reject(fn (TheatreCase $c): bool => $slots->has($c->id) || ! $shows($c))->map(fn (TheatreCase $c): array => ['id' => $c->id, 'name' => $c->name(), 'what' => $c->what, 'side' => $c->side, 'urgent' => $c->urgent !== null, 'day' => $c->day, 'at' => $c->at === null ? null : $this->time($c->at, $country), 'surgeon' => (string) $names->get($c->surgeon_id), 'told' => $c->operation_id !== null])->all()),
            'places' => array_values($places->map(fn (TheatrePlace $p): array => ['id' => $p->id, 'kind' => $p->kind, 'name' => $p->name, 'minutes' => $p->minutes])->all()), 'people' => array_values($staff->map(fn (StaffMember $m): array => ['id' => $m->id, 'name' => $m->name, 'away' => in_array($m->id, $away, true)])->all()), 'chart' => $this->chart($country)];
    }

    /** @return array{labels: list<string>, planned: list<int>, real: list<int>} Minutes in the room, only of operations that have both */
    private function chart(Country $country): array
    {
        $days = array_map(fn (int $n): string => $country->today()->subDays($n)->toDateString(), array_reverse(range(0, $this->rules->number('days') - 1)));
        $slots = TheatreSlot::query()->whereNull('off_at')->where('from_at', '>=', Carbon::parse($days[0], $country->timezone)->utc())->get();
        $times = $this->times($slots->pluck('case_id')->all());
        $planned = $real = array_fill_keys($days, 0);

        foreach ($slots as $s) {
            $d = $s->from_at->copy()->setTimezone($country->timezone)->toDateString();
            $t = $times[$s->case_id] ?? [];

            if (isset($t['room'], $t['out'], $planned[$d])) {
                $planned[$d] += (int) round($s->from_at->diffInMinutes($s->till_at));
                $real[$d] += (int) round($t['room']->diffInMinutes($t['out']));
            }
        }

        return ['labels' => array_map(fn (string $d): string => Carbon::parse($d)->format('j M'), $days), 'planned' => array_values($planned), 'real' => array_values($real)];
    }

    /**
     * @param  array<array-key, mixed>  $cases
     * @return array<string, array<string, Carbon>> The newest time of each moment
     */
    private function times(array $cases): array
    {
        $out = [];

        foreach (TheatreTime::query()->whereIn('case_id', $cases)->orderBy('id')->get() as $t) {
            $out[$t->case_id][$t->moment] = $t->at;
        }

        return $out;
    }

    private function time(Carbon $at, Country $country): string
    {
        return $at->copy()->setTimezone($country->timezone)->format('Y-m-d H:i');
    }
}
