<?php

declare(strict_types=1);

namespace App\WardPilot;

use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Quality\QualityTask;
use App\Wards\Bed;
use App\Wards\BedTime;
use App\Wards\Stay;
use App\Wards\WardGate;
use Illuminate\Support\Collection;

/**
 * What is open, what is missing, and how far it is. Counted from the lines, never kept.
 *
 * @phpstan-import-type Row from ChartCompare
 *
 * @phpstan-type Told array{line: int, kind: string, words: string, state: string, ours: ?array{kind: string, words: string, value: string, at: ?int}, theirs: ?array{kind: string, words: string, value: string, at: ?int}, minutes: ?int, answer: ?PilotAnswer, open: bool, waits: bool}
 */
final class PilotState
{
    /** @var array<string, list<Row>> The two charts of a line never change */
    private array $compared = [];

    public function __construct(private readonly PilotRules $rules, private readonly WardGate $gate) {}

    /** @return Collection<string, PilotTick> The newest one of each line */
    public function ticks(WardPilot $p): Collection
    {
        return PilotTick::query()->where('pilot_id', $p->id)->orderBy('id')->get()->toBase()->keyBy('ready');
    }

    public function notReady(WardPilot $p): int
    {
        $ticks = $this->ticks($p);

        return count(array_filter($p->ready, fn (array $r): bool => ($ticks->get($r['key'])->done ?? false) === false));
    }

    public function paused(WardPilot $p): bool
    {
        return PilotTalk::query()->where('pilot_id', $p->id)->orderByDesc('created_at')->orderByDesc('id')->value('go') === 'pause';
    }

    /** @return Collection<int, PilotChart> The newest on top */
    public function charts(WardPilot $p): Collection
    {
        return PilotChart::query()->where('pilot_id', $p->id)->orderByDesc('created_at')->orderByDesc('id')->get()->toBase();
    }

    /** @return list<Row> */
    public function rows(PilotChart $c): array
    {
        return $this->compared[$c->id] ??= ChartCompare::of($c->ours, $c->theirs, $c->minutes, $this->rules->number('pairMinutes'));
    }

    /**
     * @param  list<string>  $charts
     * @return Collection<int, PilotAnswer> Oldest first
     */
    public function answers(array $charts): Collection
    {
        return PilotAnswer::query()->whereIn('chart_id', $charts)->orderBy('id')->get()->toBase();
    }

    /**
     * @param  Collection<int, PilotAnswer>  $answers  Of this chart, oldest first
     * @return list<Told>
     */
    public function told(PilotChart $c, Collection $answers, WardPilot $p): array
    {
        $by = $answers->groupBy('line');

        return array_map(function (array $r) use ($by, $p): array {
            $mine = $by->get($r['line']) ?? new Collection;
            $last = $mine->last();
            // Whoever leads has to have looked at what could have harmed.
            $waits = $last !== null && $mine->contains('care', true) && ! in_array($last->made_by, [$p->doctor_id, $p->nurse_id], true);

            return [...$r, 'answer' => $last, 'waits' => $waits, 'open' => $r['state'] !== 'same' && ($last === null || $waits || $this->rules->reasons[$last->reason]['breaks'])];
        }, $this->rows($c));
    }

    /** @return array{charts: int, lines: int, same: int, open: int, care: int, tasks: int} */
    public function counts(WardPilot $p): array
    {
        $charts = $this->charts($p);
        $answers = $this->answers(array_values($charts->map(fn (PilotChart $c): string => $c->id)->all()))->groupBy('chart_id');
        $n = ['charts' => $charts->count(), 'lines' => 0, 'same' => 0, 'open' => 0, 'care' => 0, 'tasks' => QualityTask::query()->where('pilot_id', $p->id)->where(fn ($q) => $q->whereNull('done_at')->orWhere('look', 'wait'))->count()];

        foreach ($charts as $c) {
            foreach ($this->told($c, $answers->get($c->id) ?? new Collection, $p) as $r) {
                $n['lines']++;
                $n['same'] += (int) ($r['state'] === 'same');
                $n['open'] += (int) $r['open'];
                $n['care'] += (int) $r['waits'];
            }
        }

        return $n;
    }

    /** @return list<'days'|'charts'|'open'|'care'|'paused'|'tasks'> What has to be done before a lead can sign */
    public function missing(WardPilot $p, string $today): array
    {
        $n = $this->counts($p);

        return array_keys(array_filter(['days' => $today < $p->to_on, 'charts' => $n['charts'] < $p->least, 'open' => $n['open'] > $n['care'], 'care' => $n['care'] > 0, 'paused' => $this->paused($p), 'tasks' => $n['tasks'] > 0]));
    }

    /** Of all that a lead looks at. One more chart or answer, and an old signature says so. */
    public function print(WardPilot $p): string
    {
        $charts = $this->charts($p)->map(fn (PilotChart $c): string => $c->id)->all();
        sort($charts);

        return hash('sha256', json_encode([$p->id, $p->to_on, $p->least, $charts, $this->answers($charts)->max('id'), PilotTalk::query()->where('pilot_id', $p->id)->where('go', 'pause')->count()], JSON_THROW_ON_ERROR));
    }

    /** @return list<string> Everybody who lay on this ward since the first day */
    public function stays(WardPilot $p): array
    {
        return array_values(BedTime::query()->whereIn('bed_id', Bed::query()->where('ward_id', $p->ward_id)->select('id'))->where(fn ($q) => $q->whereNull('until_at')->orWhere('until_at', '>', $p->begun_at ?? now()))->distinct()->pluck('stay_id')->map(strval(...))->all());
    }

    /** @return list<array{stay: string, name: string, bed: string}> Who lies there now, in the order of the beds */
    public function people(WardPilot $p, Centre $centre, StaffMember $me): array
    {
        if (! $this->gate->shows($centre, $me, $p->ward_id)) {
            return [];
        }

        $beds = Bed::query()->where('ward_id', $p->ward_id)->pluck('name', 'id');
        $times = BedTime::query()->whereNull('until_at')->whereIn('bed_id', $beds->keys())->pluck('bed_id', 'stay_id');
        $rows = Stay::query()->with(['patient' => fn ($q) => $q->withoutGlobalScope('real')])->where('state', 'in')->whereIn('id', $times->keys())->get()->toBase()->map(fn (Stay $s): array => ['stay' => $s->id, 'name' => $s->patient->name(), 'bed' => (string) $beds->get((string) $times->get($s->id))]);

        return array_values($rows->sort(fn (array $a, array $b): int => strnatcmp($a['bed'], $b['bed']) ?: strcmp($a['stay'], $b['stay']))->all());
    }

    /**
     * Whose chart comes next. The program chooses, so that nobody only takes the easy ones: whoever was compared least, and then by chance.
     *
     * @return array{stay: ?string, name: string, bed: string}
     */
    public function next(WardPilot $p, Centre $centre, StaffMember $me): array
    {
        $seen = $this->charts($p)->countBy('stay_id');
        $people = $this->people($p, $centre, $me);
        usort($people, fn (array $a, array $b): int => [$seen->get($a['stay'], 0), hash('sha256', $p->id.$a['stay'])] <=> [$seen->get($b['stay'], 0), hash('sha256', $p->id.$b['stay'])]);

        return $people[0] ?? ['stay' => null, 'name' => '', 'bed' => ''];
    }

    /** Does this line belong to this pilot? "a" and a number: a difference. Eight letters: said in a talk. */
    public function known(WardPilot $p, string $line): bool
    {
        if (preg_match('/^a(\d{1,18})$/', $line, $m) === 1) {
            $answer = PilotAnswer::query()->find((int) $m[1]);

            if ($answer !== null && PilotChart::query()->where('pilot_id', $p->id)->whereKey($answer->chart_id)->exists()) {
                return true;
            }
        }

        return PilotTalk::query()->where('pilot_id', $p->id)->get()->contains(fn (PilotTalk $t): bool => in_array($line, array_column($t->points, 'key'), true));
    }
}
