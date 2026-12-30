<?php

declare(strict_types=1);

namespace App\Monitors;

use App\Access\Ability;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Machines\CentreMachine;
use App\Specialists\SpecialistBook;
use App\Theatre\TheatreCase;
use App\Wards\Stay;
use App\Wards\WardGate;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** The numbers of one operation, and the list of monitors. */
final readonly class MonitorPages
{
    public function __construct(private MonitorRules $rules, private MonitorDesk $desk, private SpecialistBook $people, private WardGate $gate) {}

    /** @return array<string, mixed> */
    public function case(string $id, Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $case = TheatreCase::query()->with(['patient', 'arrival'])->findOrFail($id);
        $file = $case->file();
        $stay = $file === null ? null : Stay::query()->whereIn('state', ['asked', 'in'])->where('patient_id', $file->id)->first();
        abort_unless($this->gate->shows($centre, $me, $stay?->ward_id), 404);
        $file === null || $this->people->read('theatre', $file, $me);
        $names = StaffMember::query()->pluck('name', 'id');
        $links = MonitorLink::query()->where('case_id', $id)->orderBy('since')->orderBy('id')->get()->toBase();
        $monitors = Monitor::query()->orderBy('place')->orderBy('name')->get()->keyBy('id');
        $may = $me->may(Ability::ConnectMonitors) && $case->off_at === null;
        $numbers = $this->numbers($case);
        $own = $numbers->groupBy(fn (MonitorNumber $n): string => $n->link_id ?? '');
        $times = fn (MonitorLink $l): array => array_values(($own->get($l->id) ?? new Collection)->map(fn (MonitorNumber $n): Carbon => $n->at)->all());
        $marks = MonitorMark::query()->where('case_id', $id)->orderBy('created_at')->orderBy('id')->get()->toBase();
        $gaps = $links->where('ended', '<>', 'wrong')->flatMap(fn (MonitorLink $l): array => array_map(fn (array $g): array => ['from' => $this->time($g[0], $country), 'till' => $this->time($g[1], $country), 'minutes' => (int) floor($g[0]->diffInSeconds($g[1]) / 60), 'open' => $l->till === null && ($times($l) === [] || max($times($l))->lt($g[1])), 'monitor' => (string) $monitors->get($l->monitor_id)?->name], Gaps::between($l->since, $l->till ?? now(), $times($l), $this->rules->number('gap'))));

        return [
            'id' => $id, 'name' => $case->name(), 'number' => $file?->file_number, 'what' => $case->what, 'day' => $case->day, 'open' => $case->closed_at === null && $case->off_at === null, 'may' => $may, 'at' => $this->time(now(), $country), 'every' => $this->rules->number('every'),
            'links' => array_values($links->map(function (MonitorLink $l) use ($monitors, $names, $country, $times, $own): array {
                $m = $monitors->firstOrFail('id', $l->monitor_id);
                $last = $times($l) === [] ? null : max($times($l));

                return ['id' => $l->id, 'monitor' => $m->name, 'place' => $m->place, 'since' => $this->time($l->since, $country), 'by' => (string) $names->get($l->made_by), 'till' => $l->till === null ? null : $this->time($l->till, $country), 'ended' => $l->ended === null ? null : $this->rules->ends[$l->ended], 'wrong' => $l->ended === 'wrong',
                    'sure' => Gaps::sure($l->sure_at, $l->till ?? now(), $times($l), $this->rules->number('again')), 'compared' => $l->sure_at === null ? null : ['by' => (string) $names->get((string) $l->sure_by), 'at' => $this->time($l->sure_at, $country)],
                    'state' => $this->desk->state($m), 'drift' => $m->drift, 'quiet' => $l->till === null ? (int) floor(($last ?? $l->since)->diffInSeconds(now()) / 60) : null, 'last' => $last === null ? null : $this->time($last, $country), 'missing' => $l->till === null ? $this->missing($own->get($l->id) ?? new Collection) : []];
            })->all()),
            'signs' => $this->signs($numbers, $marks->whereNull('undone_at'), $country), 'gaps' => array_values($gaps->sortBy('from')->all()),
            'typed' => array_values($numbers->whereNotNull('made_by')->sortByDesc('at')->map(fn (MonitorNumber $n): array => ['id' => $n->id, 'at' => $this->time($n->at, $country), 'by' => (string) $names->get((string) $n->made_by), 'written' => $n->at->diffInMinutes($n->created_at) > 10 ? $this->time($n->created_at, $country) : null, 'values' => $n->values])->all()),
            'marks' => array_values($marks->map(fn (MonitorMark $m): array => ['id' => $m->id, 'sign' => $m->sign, 'since' => $this->time($m->since, $country), 'till' => $this->time($m->till, $country), 'words' => $m->words, 'by' => (string) $names->get($m->made_by), 'undone' => $m->undone_at === null ? null : (string) $names->get((string) $m->undone_by)])->all()),
            'monitors' => $may && $case->closed_at === null ? $this->choice($monitors->values(), $id, $country) : [],
        ];
    }

    /**
     * Every number that is shown: not of a link that was wrong, and nothing after its end.
     *
     * @return Collection<int, MonitorNumber>
     */
    public function numbers(TheatreCase $case): Collection
    {
        $links = MonitorLink::query()->where('case_id', $case->id)->get()->keyBy('id');

        return MonitorNumber::query()->where('case_id', $case->id)->orderBy('at')->orderBy('id')->get()->toBase()->filter(function (MonitorNumber $n) use ($links): bool {
            $l = $n->link_id === null ? null : $links->firstOrFail('id', $n->link_id);

            return $l === null || ($l->ended !== 'wrong' && ($l->till === null || $n->at->lte($l->till)));
        })->values();
    }

    /** @return array<string, mixed> */
    public function list(Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $names = StaffMember::query()->pluck('name', 'id');
        $may = $me->may(Ability::SetUpMonitors);
        $monitors = Monitor::query()->orderByRaw("state = 'stopped'")->orderBy('place')->orderBy('name')->get();
        $now = MonitorLink::query()->whereNull('till')->get()->keyBy('monitor_id');
        $cases = TheatreCase::query()->with(['patient', 'arrival'])->whereIn('id', $now->pluck('case_id'))->get()->keyBy('id');
        $machines = CentreMachine::query()->where('stage', '<>', 'gone')->orderBy('name')->get()->keyBy('id');

        return ['can' => $may, 'at' => $this->time(now(), $country), 'every' => $this->rules->number('every'), 'machines' => $may ? array_values($machines->map(fn (CentreMachine $m): array => ['id' => $m->id, 'name' => trim("{$m->name}, {$m->place}", ', ')])->all()) : [], 'chart' => $this->chart($country),
            'rows' => array_values($monitors->map(function (Monitor $m) use ($now, $cases, $machines, $names, $country, $may): array {
                $case = $now->has($m->id) ? $cases->firstOrFail('id', $now->firstOrFail('monitor_id', $m->id)->case_id) : null;
                $machine = $m->machine_id === null ? null : $machines->get($m->machine_id);

                return ['id' => $m->id, 'name' => $m->name, 'place' => $m->place, 'serial' => $m->serial, 'machine' => $m->machine_id, 'service' => $machine?->nextOn(), 'out' => $machine?->stage === 'out', 'state' => $this->desk->state($m), 'heard' => $m->beat_at === null ? null : $this->time($m->beat_at, $country), 'drift' => $m->drift, 'codes' => $m->codes, 'strange' => $may ? $m->strange : [], 'keyAt' => $m->state === 'on' && $m->key_at !== null ? $this->time($m->key_at, $country) : null, 'by' => (string) $names->get($m->set_by),
                    'with' => $case === null ? null : ['id' => $case->id, 'name' => $case->name(), 'since' => $this->time($now->firstOrFail('monitor_id', $m->id)->since, $country)]];
            })->all())];
    }

    /**
     * Minutes with and without numbers while a monitor was connected.
     *
     * @return array{labels: list<string>, with: list<int>, without: list<int>}
     */
    private function chart(Country $country): array
    {
        $days = array_map(fn (int $n): Carbon => $country->today()->subDays($n), array_reverse(range(0, $this->rules->number('days') - 1)));
        $links = MonitorLink::query()->where('since', '>=', $days[0]->copy()->utc())->where(fn ($q) => $q->whereNull('ended')->orWhere('ended', '<>', 'wrong'))->get();
        // Only the times. Nothing is unlocked for a count.
        $times = MonitorNumber::query()->whereIn('link_id', $links->modelKeys())->orderBy('at')->get(['id', 'centre_id', 'link_id', 'at'])->toBase()->groupBy('link_id');
        [$with, $without] = [array_fill(0, count($days), 0), array_fill(0, count($days), 0)];
        $at = array_flip(array_map(fn (Carbon $d): string => $d->toDateString(), $days));

        foreach ($links as $l) {
            $i = $at[$l->since->copy()->setTimezone($country->timezone)->toDateString()] ?? null;

            if ($i === null) {
                continue;
            }

            $till = $l->till ?? now();
            $gap = Gaps::minutes(Gaps::between($l->since, $till, array_values(($times->get($l->id) ?? new Collection)->map(fn (MonitorNumber $n): Carbon => $n->at)->filter(fn (Carbon $t): bool => $t->lte($till))->all()), $this->rules->number('gap')));
            $without[$i] += $gap;
            $with[$i] += max(0, (int) round($l->since->diffInSeconds($till) / 60) - $gap);
        }

        return ['labels' => array_map(fn (Carbon $d): string => $d->format('j M'), $days), 'with' => array_values($with), 'without' => array_values($without)];
    }

    /**
     * @param  Collection<int, Monitor>  $monitors
     * @return list<array<string, mixed>>
     */
    private function choice(Collection $monitors, string $caseId, Country $country): array
    {
        $now = MonitorLink::query()->whereNull('till')->get()->keyBy('monitor_id');
        $out = CentreMachine::query()->where('stage', 'out')->pluck('id')->all();

        return array_values($monitors->filter(fn (Monitor $m): bool => $m->state === 'on' && $now->get($m->id)?->case_id !== $caseId)->map(fn (Monitor $m): array => ['id' => $m->id, 'name' => $m->name, 'place' => $m->place, 'state' => $this->desk->state($m), 'busy' => $now->has($m->id) ? $this->time($now->firstOrFail('monitor_id', $m->id)->since, $country) : null, 'out' => in_array($m->machine_id, $out, true)])->all());
    }

    /**
     * One point for each minute, for the monitor and for what was typed: the newest one in it. Nothing is worked out, and nothing is smoothed.
     *
     * @param  Collection<int, MonitorNumber>  $numbers
     * @param  Collection<int, MonitorMark>  $marks
     * @return list<array{key: string, title: string, unit: string, points: list<array{0: string, 1: float, 2: 'monitor'|'typed', 3: bool}>}>
     */
    private function signs(Collection $numbers, Collection $marks, Country $country): array
    {
        $points = [];

        foreach ($numbers as $n) {
            $minute = $this->time($n->at, $country);
            $from = $n->link_id === null ? 'typed' : 'monitor';

            foreach ($n->values as $sign => [$value, $unit]) {
                $crossed = $marks->contains(fn (MonitorMark $m): bool => ($m->sign === null || $m->sign === $sign) && $n->at->betweenIncluded($m->since, $m->till));
                // Two units on one scale would lie. Then each has a line of its own.
                // What a person typed never hides what the monitor wrote, and the other way round.
                $points[$sign][$unit]["{$minute} {$from}"] = [$minute, (float) $value, $from, $crossed];
            }
        }

        $out = [];

        foreach ($this->rules->signs as $key => $s) {
            foreach ($points[$key] ?? [] as $unit => $rows) {
                $out[] = ['key' => $key, 'title' => $s['title'], 'unit' => $unit, 'points' => array_values($rows)];
            }
        }

        return $out;
    }

    /**
     * Signs that came before and do not come now, while others still do: a clip that has fallen off.
     *
     * @param  Collection<int, MonitorNumber>  $numbers  Of one link, in order
     * @return list<string>
     */
    private function missing(Collection $numbers): array
    {
        $last = [];

        foreach ($numbers as $n) {
            foreach (array_keys($n->values) as $sign) {
                $last[$sign] = $n->at;
            }
        }

        return array_map(fn (string $k): string => $this->rules->signs[$k]['title'], array_keys(array_filter($last, fn (Carbon $at, string $k): bool => $this->rules->signs[$k]['steady'] && $at->lt(now()->subMinutes($this->rules->number('gap'))), ARRAY_FILTER_USE_BOTH)));
    }

    private function time(Carbon $at, Country $country): string
    {
        return $at->copy()->setTimezone($country->timezone)->format('Y-m-d H:i');
    }
}
