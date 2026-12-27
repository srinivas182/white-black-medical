<?php

declare(strict_types=1);

namespace App\LabQuality;

use App\Access\Ability;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Lab\LabMachine;
use App\Lab\LabMachineCheck;
use App\Lab\LabResult;
use App\Lab\LabRules;
use App\Lab\LabSample;
use App\Lab\LabTest;
use App\Lab\LabWork;
use App\Quality\QualityRules;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** How the own laboratory works. Tubes have their code here, never the name of a patient. */
final readonly class LabQualityReport
{
    /** In time is counted against the minutes that the laboratory typed for each test. */
    private const string TIMES = 'count(*) as many, count(*) filter (where first_out_at <= due_at) as good, percentile_disc(0.5) within group (order by extract(epoch from first_out_at - came_at) / 60) as middle, percentile_disc(0.9) within group (order by extract(epoch from first_out_at - came_at) / 60) as slow';

    public function __construct(private LabQualityRules $rules, private QualityRules $quality, private LabRules $lab, private MethodReport $methods) {}

    /** For the menu: late now, proof to look at, and repairs whose day has passed. */
    public function waiting(Centre $centre): int
    {
        return $this->late()->count() + LabFix::query()->where(fn ($q) => $q->where('step', 'proof')->orWhere(fn ($w) => $w->whereIn('step', ['open', 'doing'])->where('due_on', '<', $this->today($centre))))->count();
    }

    /** @return array<string, mixed> */
    public function board(Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $days = $this->rules->number('days');
        $since = now()->subDays($days);
        $names = StaffMember::query()->pluck('name', 'id');
        $minutes = LabTest::query()->get(['id', 'centre_id', 'name', 'ready_minutes'])->keyBy('id');
        [$now, $before] = [$this->times($this->out($since)), $this->times($this->out($since->copy()->subDays($days), $since))];
        $methods = $this->methods->rows($centre);
        $fixes = LabFix::query()->where(fn ($q) => $q->where('step', '<>', 'closed')->orWhere('closed_at', '>=', $since))->orderByRaw("step = 'closed', due_on")->limit(100)->get();

        return [
            'numbers' => [
                'percent' => $now['percent'], 'before' => $before['percent'], 'many' => $now['many'], 'late' => $this->late()->count(), 'corrections' => count($corrections = $this->corrections($since, null, $centre)), 'fixes' => $fixes->where('step', '<>', 'closed')->count(),
                'unread' => array_sum(array_map(fn (array $m): int => $m['number'] === null ? 0 : count(array_diff($m['must'], $m['has'])), $methods)),
                'ending' => count(array_filter($methods, fn (array $m): bool => $m['days'] !== null && $m['days'] <= $this->rules->number('soonDays'))),
            ],
            'late' => array_values($this->late()->with('sample')->orderBy('due_at')->limit(50)->get()->map(fn (LabWork $w): array => [
                'id' => $w->id, 'test' => $w->test, 'testId' => $w->test_id, 'code' => (string) $w->sample->code, 'urgent' => $w->urgent, 'state' => $w->state, 'by' => $w->state === 'typed' ? (string) $names->get((string) $w->typed_by) : '', 'minutes' => $w->due_at === null ? 0 : (int) $w->due_at->diffInMinutes(now()),
            ])->all()),
            'weeks' => $this->weeks($country), 'hours' => $this->per('hour', $since, $country), 'weekdays' => $this->per('isodow', $since, $country),
            'tests' => array_values($this->out($since)->groupBy('test_id')->selectRaw('test_id, '.self::TIMES)->get()->map(fn (object $r): array => ['id' => (string) $r->test_id, 'name' => (string) $minutes->get($r->test_id)?->name, 'target' => $minutes->get($r->test_id)?->ready_minutes, 'many' => (int) $r->many, 'percent' => $this->percent((int) $r->good, (int) $r->many), 'middle' => (int) round((float) $r->middle), 'slow' => (int) round((float) $r->slow)])->sortBy('percent')->all()),
            'noTarget' => array_values($minutes->whereNull('ready_minutes')->pluck('name')->all()),
            'corrections' => array_slice($corrections, 0, 50), 'machines' => $this->machines($since, null, $centre), 'samples' => $this->samples($since, null, $centre),
            'causes' => $this->causes($since), 'fixes' => array_values($fixes->map(fn (LabFix $f): array => $this->row($f, $names, $centre))->all()),
            'team' => $this->team(), 'today' => $country->today()->toDateString(), 'me' => $me->id,
        ];
    }

    /** @return array<string, mixed> */
    public function fix(LabFix $f, Centre $centre, StaffMember $me): array
    {
        $names = StaffMember::query()->pluck('name', 'id');
        $keep = $me->may(Ability::KeepLab);
        $mine = $f->for_id === $me->id || $keep;

        return [
            ...$this->row($f, $names, $centre), 'about' => $this->about($f, $centre), 'why' => (string) $f->why, 'what' => (string) $f->what, 'proof' => (string) $f->proof, 'doneBy' => (string) $names->get((string) $f->done_by), 'closedBy' => (string) $names->get((string) $f->closed_by),
            'doneAt' => $f->done_at === null ? null : $this->at($f->done_at, $centre), 'closedAt' => $f->closed_at === null ? null : $this->at($f->closed_at, $centre), 'forId' => $f->for_id, 'numbers' => $this->beforeAndAfter($f),
            'lines' => array_values(LabFixLine::query()->where('fix_id', $f->id)->orderByDesc('id')->get()->map(fn (LabFixLine $l): array => ['id' => $l->id, 'words' => $l->words, 'by' => $l->actor, 'at' => $this->at($l->created_at, $centre)])->all()),
            'may' => ['plan' => $mine && in_array($f->step, ['open', 'doing'], true), 'done' => $mine && $f->step === 'doing', 'judge' => $keep && $f->step === 'proof' && $f->done_by !== $me->id, 'hand' => $keep && $f->step !== 'closed'],
            'team' => $keep ? $this->team() : [], 'today' => $this->today($centre), 'keep' => $keep,
        ];
    }

    /** @return array<string, mixed> For somebody who inspects. No name of a patient, and no word that we are accredited */
    public function paper(string $from, string $to, Centre $centre): array
    {
        $zone = Country::of($centre->country)->timezone;
        [$start, $end] = [Carbon::parse($from, $zone)->startOfDay()->utc(), Carbon::parse($to, $zone)->endOfDay()->utc()];
        $names = StaffMember::query()->pluck('name', 'id');
        $minutes = LabTest::query()->get(['id', 'centre_id', 'name', 'ready_minutes'])->keyBy('id');
        $versions = LabMethodVersion::query()->where('state', 'current')->get()->keyBy('method_id');

        return [
            'from' => $from, 'to' => $to,
            'tests' => array_values($this->out($start, $end)->groupBy('test_id')->selectRaw('test_id, '.self::TIMES)->get()->map(fn (object $r): array => ['name' => (string) $minutes->get($r->test_id)?->name, 'target' => $minutes->get($r->test_id)?->ready_minutes, 'many' => (int) $r->many, 'percent' => $this->percent((int) $r->good, (int) $r->many), 'middle' => (int) round((float) $r->middle), 'slow' => (int) round((float) $r->slow)])->sortBy('name')->all()),
            'corrections' => $this->corrections($start, $end, $centre), 'machines' => $this->machines($start, $end, $centre), 'samples' => $this->samples($start, $end, $centre),
            'checks' => LabMachineCheck::query()->where('kind', 'check')->whereBetween('created_at', [$start, $end])->count(),
            'fixes' => array_values(LabFix::query()->whereBetween('created_at', [$start, $end])->orderBy('number')->get()->map(fn (LabFix $f): array => [...$this->row($f, $names, $centre), 'about' => $this->about($f, $centre), 'why' => (string) $f->why, 'what' => (string) $f->what, 'proof' => (string) $f->proof, 'closedBy' => (string) $names->get((string) $f->closed_by), 'closedAt' => $f->closed_at === null ? null : $this->at($f->closed_at, $centre)])->all()),
            'methods' => array_map(fn (array $m): array => ['name' => $m['name'], 'tests' => $m['tests'], 'number' => $m['number'], 'until' => $m['until'], 'over' => $m['days'] !== null && $m['days'] < 0, 'by' => (string) $names->get((string) $versions->get($m['id'])?->approved_by), 'at' => ($at = $versions->get($m['id'])?->approved_at) === null ? null : $this->at($at, $centre), 'readers' => count(array_intersect($m['must'], $m['has'])), 'people' => count($m['must'])], $this->methods->rows($centre)),
        ];
    }

    /** @return \Illuminate\Database\Eloquent\Builder<LabWork> */
    private function late(): \Illuminate\Database\Eloquent\Builder
    {
        return LabWork::query()->where('outside', false)->whereIn('state', ['todo', 'typed'])->whereNull('released_id')->where('due_at', '<', now());
    }

    /** Went out in this time, and had a time to keep. */
    private function out(Carbon $from, ?Carbon $to = null): Builder
    {
        return LabWork::query()->toBase()->where('outside', false)->whereNotNull('due_at')->where('first_out_at', '>=', $from)->when($to !== null, fn ($q) => $q->where('first_out_at', '<', $to));
    }

    /** @return array{many: int, good: int, percent: ?int} */
    private function times(Builder $of): array
    {
        $r = $of->selectRaw('count(*) as many, count(*) filter (where first_out_at <= due_at) as good')->first();
        [$many, $good] = [(int) ($r->many ?? 0), (int) ($r->good ?? 0)];

        return ['many' => $many, 'good' => $good, 'percent' => $this->percent($good, $many)];
    }

    private function percent(int $good, int $of): ?int
    {
        // Never 100 when one was late.
        return $of === 0 ? null : ($good === $of ? 100 : min(99, (int) round(100 * $good / $of)));
    }

    /** @return array{labels: list<string>, percent: list<int>, many: list<int>} Weeks without a result are left out */
    private function weeks(Country $country): array
    {
        $from = Carbon::parse($country->today()->toDateString(), $country->timezone)->startOfWeek()->subWeeks($this->rules->number('weeks') - 1);
        $rows = $this->out($from->copy()->utc())->selectRaw("date_trunc('week', first_out_at at time zone ?)::date::text as week, count(*) as many, count(*) filter (where first_out_at <= due_at) as good", [$country->timezone])->groupBy('week')->orderBy('week')->get();

        return ['labels' => array_values($rows->map(fn (object $r): string => Carbon::parse($r->week)->format('j M'))->all()), 'percent' => array_values($rows->map(fn (object $r): int => (int) $this->percent((int) $r->good, (int) $r->many))->all()), 'many' => array_values($rows->map(fn (object $r): int => (int) $r->many)->all())];
    }

    /**
     * @param  'hour'|'isodow'  $what  When the tube came in
     * @return list<array{at: int, minutes: int, many: int, percent: int}>
     */
    private function per(string $what, Carbon $since, Country $country): array
    {
        return array_values($this->out($since)->selectRaw("extract({$what} from came_at at time zone ?)::int as at, ".self::TIMES, [$country->timezone])->groupBy('at')->orderBy('at')->get()->map(fn (object $r): array => ['at' => (int) $r->at, 'minutes' => (int) round((float) $r->middle), 'many' => (int) $r->many, 'percent' => (int) $this->percent((int) $r->good, (int) $r->many)])->all());
    }

    /** @return list<array<string, mixed>> Results that went out wrong and were corrected. Has the care team read the new one? */
    private function corrections(Carbon $from, ?Carbon $to, Centre $centre): array
    {
        $results = LabResult::query()->whereNotNull('reason')->where('created_at', '>=', $from)->when($to !== null, fn ($q) => $q->where('created_at', '<=', $to))->orderByDesc('created_at')->limit(500)->get();
        $works = LabWork::query()->with('sample')->whereKey($results->pluck('work_id')->unique()->all())->get()->keyBy('id');
        $versions = LabResult::query()->whereKey($works->pluck('released_id')->filter()->all())->pluck('version', 'id');
        $names = StaffMember::query()->pluck('name', 'id');
        $fixes = $this->fixesOf('result_id', $results->pluck('id')->all());
        $found = [];

        foreach ($results as $r) {
            $w = $works->get($r->work_id);

            // Typed, but not out yet.
            if ($w === null || (int) ($versions[$w->released_id] ?? 0) < $r->version) {
                continue;
            }

            $last = $w->released_id === $r->id;
            $found[] = ['id' => $r->id, 'workId' => $w->id, 'test' => $w->test, 'code' => (string) $w->sample->code, 'reason' => (string) $r->reason, 'version' => $r->version, 'at' => $this->at($r->created_at, $centre), 'last' => $last, 'read' => $last && $w->seen_at !== null ? $this->at($w->seen_at, $centre).', '.$names->get((string) $w->seen_by) : null, 'fix' => $fixes[$r->id] ?? null];
        }

        return $found;
    }

    /** @return list<array<string, mixed>> Checks that failed */
    private function machines(Carbon $from, ?Carbon $to, Centre $centre): array
    {
        $checks = LabMachineCheck::query()->where('ok', false)->where('created_at', '>=', $from)->when($to !== null, fn ($q) => $q->where('created_at', '<=', $to))->latest('id')->limit(200)->get();
        $names = LabMachine::query()->pluck('name', 'id');
        $fixes = $this->fixesOf('check_id', $checks->pluck('id')->all());

        return array_values($checks->map(fn (LabMachineCheck $c): array => [
            'id' => (string) $c->id, 'name' => (string) $names->get($c->machine_id), 'closed' => $c->kind === 'closed', 'words' => (string) $c->words, 'at' => $this->at($c->created_at, $centre), 'fix' => $fixes[$c->id] ?? null,
            'values' => implode(', ', array_map(fn (array $v): string => trim("{$v['name']} {$v['value']} {$v['unit']}")." instead of {$v['low']} to {$v['high']}", array_values(array_filter($c->values, fn (array $v): bool => ! $v['ok'])))),
        ])->all());
    }

    /** @return list<array<string, mixed>> Tubes that the laboratory could not use */
    private function samples(Carbon $from, ?Carbon $to, Centre $centre): array
    {
        $samples = LabSample::query()->where('state', 'refused')->where('ended_at', '>=', $from)->when($to !== null, fn ($q) => $q->where('ended_at', '<=', $to))->latest('ended_at')->limit(200)->get();
        $fixes = $this->fixesOf('sample_id', $samples->pluck('id')->all());

        return array_values($samples->map(fn (LabSample $s): array => ['id' => $s->id, 'code' => (string) $s->code, 'tests' => implode(', ', $s->tests), 'why' => $this->refused($s), 'at' => $s->ended_at === null ? '' : $this->at($s->ended_at, $centre), 'fix' => $fixes[$s->id] ?? null])->all());
    }

    private function refused(LabSample $s): string
    {
        return $s->refusal === 'other' || ! isset($this->lab->refusals[(string) $s->refusal]) ? (string) ($s->problem ?? 'Something else') : $this->lab->refusals[(string) $s->refusal];
    }

    /**
     * @param  array<int|string, mixed>  $ids
     * @return array<int|string, array{id: string, number: int, step: string}> The newest one for each
     */
    private function fixesOf(string $column, array $ids): array
    {
        return LabFix::query()->whereIn($column, $ids)->orderBy('number')->get()->mapWithKeys(fn (LabFix $f): array => [(string) $f->getAttribute($column) => ['id' => $f->id, 'number' => $f->number, 'step' => $f->step]])->all();
    }

    /** @return list<array{name: string, value: int}> */
    private function causes(Carbon $since): array
    {
        $words = $this->quality->causes();

        return array_values(LabFix::query()->toBase()->whereNotNull('cause')->where('created_at', '>=', $since->copy()->subMonths(5))->groupBy('cause')->selectRaw('cause, count(*) as many')->orderByDesc('many')->get()->map(fn (object $r): array => ['name' => (string) ($words[$r->cause] ?? $r->cause), 'value' => (int) $r->many])->all());
    }

    /**
     * @param  Collection<array-key, mixed>  $names
     * @return array<string, mixed>
     */
    private function row(LabFix $f, Collection $names, Centre $centre): array
    {
        return ['id' => $f->id, 'number' => $f->number, 'kind' => $f->kind, 'title' => $f->title, 'for' => (string) $names->get($f->for_id), 'due' => $f->due_on, 'days' => (int) Carbon::parse($this->today($centre))->diffInDays(Carbon::parse($f->due_on), false), 'step' => $f->step, 'cause' => $f->cause === null ? '' : ($this->quality->causes()[$f->cause] ?? ''), 'causeKey' => $f->cause, 'made' => $this->at($f->created_at, $centre)];
    }

    private function about(LabFix $f, Centre $centre): string
    {
        $test = $f->test_id === null ? '' : (string) LabTest::query()->find($f->test_id)?->name;

        return match ($f->kind) {
            'correction' => ($r = LabResult::query()->find($f->result_id)) === null ? $test : "{$test}, corrected on {$r->created_at->copy()->setTimezone(Country::of($centre->country)->timezone)->format('j M Y, H:i')}: {$r->reason}",
            'late' => "{$test} is often late",
            'machine' => (string) LabMachine::query()->find($f->machine_id)?->name.': '.(LabMachineCheck::query()->find($f->check_id)->words ?? 'the check failed'),
            'sample' => ($s = LabSample::query()->find($f->sample_id)) === null ? '' : "Tube {$s->code} was refused: {$this->refused($s)}",
            default => '',
        };
    }

    /**
     * The same count before it began and after it was done. The program shows numbers, a person says if it worked.
     *
     * @return ?array{what: string, before: array{value: int, of: int}, after: ?array{value: int, of: int, days: int}}
     */
    private function beforeAndAfter(LabFix $f): ?array
    {
        $days = $this->rules->number('days');
        $count = function (Carbon $from, Carbon $to) use ($f): ?array {
            if ($f->kind === 'late' || $f->kind === 'correction') {
                $out = fn (): Builder => LabWork::query()->toBase()->where('test_id', $f->test_id)->where('first_out_at', '>=', $from)->where('first_out_at', '<', $to);

                return $f->kind === 'late' ? ['value' => $out()->whereColumn('first_out_at', '>', 'due_at')->count(), 'of' => $out()->whereNotNull('due_at')->count()]
                    : ['value' => LabResult::query()->toBase()->join('lab_works as w', 'w.id', '=', 'lab_results.work_id')->where('w.test_id', $f->test_id)->whereNotNull('lab_results.reason')->where('lab_results.created_at', '>=', $from)->where('lab_results.created_at', '<', $to)->count(), 'of' => $out()->count()];
            }

            if ($f->kind === 'machine') {
                $all = fn () => LabMachineCheck::query()->where('machine_id', $f->machine_id)->where('kind', 'check')->where('created_at', '>=', $from)->where('created_at', '<', $to);

                return ['value' => $all()->where('ok', false)->count(), 'of' => $all()->count()];
            }

            $tubes = fn () => LabSample::query()->where(fn ($q) => $q->whereBetween('here_at', [$from, $to])->orWhere(fn ($w) => $w->where('state', 'refused')->whereBetween('ended_at', [$from, $to])));

            return $f->kind === 'sample' ? ['value' => $tubes()->where('state', 'refused')->count(), 'of' => $tubes()->count()] : null;
        };
        // The moment itself counts to the time before.
        $began = $f->created_at->copy()->addSecond();
        $before = $count($began->copy()->subDays($days), $began);

        if ($before === null) {
            return null;
        }

        $end = $f->closed_at ?? now();
        $after = $f->done_at === null ? null : $count($f->done_at->copy()->addSecond(), $end->copy()->addSecond());

        return ['what' => $f->kind, 'before' => $before, 'after' => $after === null ? null : [...$after, 'days' => (int) $f->done_at->diffInDays($end)]];
    }

    /** @return list<array{id: string, name: string}> */
    private function team(): array
    {
        return array_values(StaffMember::query()->where('status', 'active')->orderBy('id')->get()->filter(FixDesk::inLab(...))->map(fn (StaffMember $m): array => ['id' => $m->id, 'name' => $m->name])->all());
    }

    private function today(Centre $centre): string
    {
        return Country::of($centre->country)->today()->toDateString();
    }

    private function at(Carbon $at, Centre $centre): string
    {
        return $at->copy()->setTimezone(Country::of($centre->country)->timezone)->format('Y-m-d H:i');
    }
}
