<?php

declare(strict_types=1);

namespace App\WardPilot;

use App\Access\Ability;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Checks\PolicyReport;
use App\Country\Country;
use App\Failures\FailDesk;
use App\Failures\FailPractice;
use App\Failures\FailRules;
use App\Look\Looks;
use App\Quality\QualityTask;
use App\Wards\Bed;
use App\Wards\BedTime;
use App\Wards\Stay;
use App\Wards\Ward;
use App\Wards\WardDrill;
use App\Wards\WardGate;
use App\Wards\WardNumber;
use App\Wards\WardPrint;
use App\Wards\WardScoreRule;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** The pages of a pilot: today, one chart, and the report. */
final readonly class PilotPages
{
    public function __construct(private PilotState $state, private PilotRules $rules, private FailRules $fails, private WardGate $gate, private Looks $looks) {}

    /** @return array<string, mixed> */
    public function board(?string $id, Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $today = $country->today()->toDateString();
        $wards = Ward::query()->where('active', true)->orderBy('name')->get()->toBase();
        $all = WardPilot::query()->orderByRaw('stopped_at is not null')->orderByDesc('created_at')->orderByDesc('id')->limit(30)->get()->toBase()->filter(fn (WardPilot $p): bool => $this->gate->shows($centre, $me, $p->ward_id))->values();
        $p = $id === null ? $all->first() : ($all->firstWhere('id', $id) ?? abort(404));
        $names = $this->names();
        $run = $me->may(Ability::RunPilot);
        $free = $wards->reject(fn (Ward $w): bool => $all->contains(fn (WardPilot $x): bool => $x->ward_id === $w->id && $x->stopped_at === null))->values();
        $wardNames = Ward::query()->pluck('name', 'id');
        $begin = $run ? ['wards' => $this->pairs($free), 'doctors' => $this->people(Ability::LeadPilotAsDoctor), 'nurses' => $this->people(Ability::LeadPilotAsNurse)] : ['wards' => [], 'doctors' => [], 'nurses' => []];
        $base = ['pilots' => array_values($all->map(fn (WardPilot $x): array => ['id' => $x->id, 'ward' => (string) $wardNames->get($x->ward_id), 'from' => $x->from_on, 'live' => $x->stopped_at === null])->all()), 'today' => $today, ...$begin, 'may' => ['run' => $run, 'compare' => $me->may(Ability::ComparePilot), 'sign' => match ($me->id) {
            $p?->doctor_id => 'doctor', $p?->nurse_id => 'nurse', default => null
        }]];

        if ($p === null) {
            return [...$base, 'pilot' => null, 'ready' => [], 'facts' => [], 'talk' => null, 'talks' => [], 'charts' => [], 'next' => null, 'people' => [], 'counts' => ['charts' => 0, 'lines' => 0, 'same' => 0, 'open' => 0, 'care' => 0, 'tasks' => 0], 'reasons' => [], 'missing' => [], 'signs' => [], 'days' => ['labels' => [], 'same' => [], 'differs' => [], 'talks' => []]];
        }

        $live = $p->begun_at !== null && $p->stopped_at === null;
        $next = $live && $me->may(Ability::ComparePilot) ? $this->state->next($p, $centre, $me) : null;
        $talks = $this->talks($p, $names, $country, $me);

        return [
            ...$base, ...$this->numbers($p, $country), 'pilot' => $this->head($p, $names, $country), 'ready' => $this->ready($p, $names, $country), 'facts' => $p->begun_at === null ? $this->facts($p, $country) : [],
            'talk' => array_find($talks, fn (array $t): bool => $t['day'] === $today), 'talks' => array_slice($talks, 0, 14), 'charts' => array_slice($this->charts($p, $names, $country, $me), 0, $this->rules->number('charts')),
            'next' => $next === null || $next['stay'] === null ? null : $next, 'people' => $live && $me->may(Ability::ComparePilot) ? $this->state->people($p, $centre, $me) : [], 'missing' => $p->begun_at === null || $p->stopped_at !== null ? [] : $this->state->missing($p, $today), 'print' => $this->state->print($p),
        ];
    }

    /** @return array<string, mixed> Typing the old chart. Nothing of ours stands here, not even how many lines we have */
    public function blank(WardPilot $p, Stay $stay, Country $country): array
    {
        $today = $country->today()->toDateString();
        $first = max($p->from_on, Carbon::parse($today)->subDays(6)->toDateString());

        return ['pilot' => ['id' => $p->id, 'system' => $p->system, 'ward' => (string) Ward::query()->whereKey($p->ward_id)->value('name')], 'stay' => $stay->id, 'name' => $stay->patient->name(), 'born' => $stay->patient->birth_date, 'bed' => $this->bed($stay->id, $p), 'first' => $first, 'today' => $today, 'yesterday' => max($first, Carbon::parse($today)->subDay()->toDateString())];
    }

    /** @return array<string, mixed> Both charts beside each other */
    public function chart(PilotChart $c, Country $country, StaffMember $me): array
    {
        $p = WardPilot::query()->findOrFail($c->pilot_id);
        $names = $this->names();
        $one = $this->line($c, $this->state->answers([$c->id]), $p, $names, $country, $me);
        $tasks = $this->tasks($p, $names, $country, $me);

        return ['pilot' => ['id' => $p->id, 'system' => $p->system, 'ward' => (string) Ward::query()->whereKey($p->ward_id)->value('name'), 'minutes' => $c->minutes, 'live' => $p->stopped_at === null], 'chart' => [...$one['chart'], 'rows' => array_map(fn (array $r): array => [
            'line' => $r['line'], 'kind' => $r['kind'], 'words' => $r['words'], 'state' => $r['state'], 'ours' => $this->side($r['ours'], $country), 'theirs' => $this->side($r['theirs'], $country), 'minutes' => $r['minutes'], 'open' => $r['open'], 'waits' => $r['waits'],
            'answer' => $r['answer'] === null ? null : ['id' => $r['answer']->id, 'reason' => $r['answer']->reason, 'words' => $r['answer']->words, 'care' => $r['answer']->care, 'by' => (string) $names->get($r['answer']->made_by), 'at' => $this->time($r['answer']->created_at, $country), 'lead' => in_array($r['answer']->made_by, [$p->doctor_id, $p->nurse_id], true)],
            'task' => $this->taskOf($one['ids'][$r['line']] ?? [], $tasks),
        ], $one['rows'])]];
    }

    /** @return array<string, mixed> What was open since the last talk */
    public function talk(WardPilot $p, Country $country, StaffMember $me): array
    {
        $names = $this->names();
        $n = $this->state->counts($p);
        $last = PilotTalk::query()->where('pilot_id', $p->id)->orderByDesc('created_at')->orderByDesc('id')->first();
        $since = $last->created_at ?? $p->begun_at ?? now();
        $late = $country->today()->toDateString();
        $tasks = QualityTask::query()->where('pilot_id', $p->id)->where(fn ($q) => $q->whereNull('done_at')->orWhere('look', 'wait'))->orderBy('due_on')->orderBy('id')->limit(12)->get();

        return [
            'pilot' => $this->head($p, $names, $country), 'since' => $last === null ? null : $this->time($since, $country), 'newCharts' => $this->state->charts($p)->filter(fn (PilotChart $c): bool => $c->created_at->gt($since))->count(), 'open' => $n['open'], 'care' => $n['care'],
            'tasks' => array_values($tasks->map(fn (QualityTask $t): array => ['id' => $t->id, 'title' => $t->title, 'who' => (string) $names->get($t->for_id), 'due' => $t->due_on, 'late' => $t->done_at === null && $t->due_on < $late])->all()),
            'said' => $last === null ? [] : array_values(array_filter($last->points, fn (array $x): bool => $x['kind'] === 'change')), 'team' => $this->people(Ability::ComparePilot),
        ];
    }

    /** @return array<string, mixed> The two weeks on paper. No patient stands on it */
    public function paper(WardPilot $p, Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $names = $this->names();
        $talks = $this->talks($p, $names, $country, $me);

        return [
            'centre' => $this->looks->of($centre)->name(), 'printed' => now()->setTimezone($country->timezone)->format('Y-m-d H:i'), 'pilot' => $this->head($p, $names, $country), ...$this->numbers($p, $country), 'missing' => $p->begun_at === null || $p->stopped_at !== null ? [] : $this->state->missing($p, $country->today()->toDateString()),
            'talks' => array_map(fn (array $t): array => ['day' => $t['day'], 'go' => $t['go'], 'words' => $t['words'], 'people' => count($t['people']), 'points' => array_map(fn (array $x): array => ['kind' => $x['kind'], 'words' => $x['words'], 'task' => $x['task']], $t['points'])], array_reverse($talks)),
            'ready' => $this->ready($p, $names, $country),
        ];
    }

    /** @return array{counts: array<string, int>, reasons: list<array{name: string, value: int}>, signs: list<array<string, mixed>>, days: array<string, list<mixed>>} */
    private function numbers(WardPilot $p, Country $country): array
    {
        $charts = $this->state->charts($p);
        $answers = $this->state->answers(array_values($charts->map(fn (PilotChart $c): string => $c->id)->all()))->groupBy('chart_id');
        $why = $days = [];

        foreach ($charts as $c) {
            $day = $c->created_at->copy()->setTimezone($country->timezone)->toDateString();
            $days[$day] ??= [0, 0];

            foreach ($this->state->told($c, $answers->get($c->id) ?? new Collection, $p) as $r) {
                $days[$day][$r['state'] === 'same' ? 0 : 1]++;

                if ($r['state'] !== 'same') {
                    $name = $r['answer'] === null ? 'Nobody has said why yet' : $this->rules->reasons[$r['answer']->reason]['title'];
                    $why[$name] = ($why[$name] ?? 0) + 1;
                }
            }
        }

        arsort($why);
        $talked = PilotTalk::query()->where('pilot_id', $p->id)->distinct()->pluck('day')->map(fn (mixed $d): string => substr((string) $d, 0, 10))->flip();
        $end = min($p->to_on, $country->today()->toDateString());
        $line = [];

        for ($d = Carbon::parse($p->from_on); $d->toDateString() <= $end && count($line) < 60; $d->addDay()) {
            $line[] = $d->toDateString();
        }

        $print = $this->state->print($p);

        return ['counts' => $this->state->counts($p), 'reasons' => array_map(fn (string $k, int $n): array => ['name' => $k, 'value' => $n], array_keys($why), array_values($why)),
            'signs' => array_values(PilotSign::query()->where('pilot_id', $p->id)->orderBy('id')->get()->keyBy('kind')->map(fn (PilotSign $s): array => ['kind' => $s->kind, 'name' => $s->name, 'words' => $s->words, 'at' => $this->time($s->created_at, $country), 'charts' => $s->charts, 'old' => $s->print !== $print])->all()),
            'days' => ['labels' => $line, 'same' => array_map(fn (string $d): int => $days[$d][0] ?? 0, $line), 'differs' => array_map(fn (string $d): int => $days[$d][1] ?? 0, $line), 'talks' => array_map(fn (string $d): bool => $talked->has($d), $line)]];
    }

    /**
     * @param  Collection<array-key, string>  $names
     * @return array<string, mixed>
     */
    private function head(WardPilot $p, Collection $names, Country $country): array
    {
        $today = $country->today();
        $days = (int) Carbon::parse($p->from_on)->diffInDays(Carbon::parse($p->to_on)) + 1;

        return [
            'id' => $p->id, 'ward' => (string) Ward::query()->whereKey($p->ward_id)->value('name'), 'system' => $p->system, 'from' => $p->from_on, 'to' => $p->to_on, 'days' => $days, 'day' => max(0, min($days, (int) Carbon::parse($p->from_on)->diffInDays(Carbon::parse($today->toDateString()), false) + 1)),
            'begun' => $p->begun_at === null ? null : $this->time($p->begun_at, $country), 'stopped' => $p->stopped_at === null ? null : ['by' => (string) $names->get((string) $p->stopped_by), 'at' => $this->time($p->stopped_at, $country), 'why' => (string) $p->why], 'paused' => $this->state->paused($p),
            'least' => $p->least, 'minutes' => $p->minutes, 'words' => $p->words, 'by' => (string) $names->get($p->made_by), 'doctor' => (string) $names->get($p->doctor_id), 'nurse' => (string) $names->get($p->nurse_id),
        ];
    }

    /**
     * @param  Collection<array-key, string>  $names
     * @return list<array<string, mixed>>
     */
    private function ready(WardPilot $p, Collection $names, Country $country): array
    {
        $ticks = $this->state->ticks($p);

        return array_map(function (array $r) use ($ticks, $names, $country): array {
            $t = $ticks->get($r['key']);

            return ['key' => $r['key'], 'words' => $r['words'], 'done' => $t === null || ! $t->done ? null : ['by' => (string) $names->get($t->made_by), 'at' => $this->time($t->created_at, $country)]];
        }, $p->ready);
    }

    /** @return list<array{words: string, ok: bool, note: string}> What the program knows from other pages. It holds nobody back */
    private function facts(WardPilot $p, Country $country): array
    {
        $plans = count(array_filter(array_keys($this->fails->kinds), fn (string $k): bool => FailDesk::agreed($k) !== null));
        $practised = FailPractice::query()->whereNotNull('ended_at')->where('stopped', false)->max('created_at');
        $drill = WardDrill::query()->where('ward_id', $p->ward_id)->max('day');
        $printed = WardPrint::query()->where('ward_id', $p->ward_id)->max('printed_at');
        $score = WardScoreRule::query()->whereNotNull('signed_at')->whereNull('off_at')->exists();
        $numbers = WardNumber::query()->whereNull('off_at')->count();
        $day = fn (mixed $at): string => is_string($at) ? Carbon::parse($at)->setTimezone($country->timezone)->format('j M Y') : 'Never';

        return [
            ['words' => 'Plans for power, network and program', 'ok' => $plans === count($this->fails->kinds), 'note' => "{$plans} of ".count($this->fails->kinds)],
            ['words' => 'A failure was practised', 'ok' => $practised !== null, 'note' => $day($practised)],
            ['words' => 'This ward has practised with paper', 'ok' => $drill !== null, 'note' => is_string($drill) ? Carbon::parse($drill)->format('j M Y') : 'Never'],
            ['words' => 'The list of this ward was printed', 'ok' => $printed !== null, 'note' => $day($printed)],
            ['words' => 'Phone numbers are on the card', 'ok' => $numbers > 0, 'note' => (string) $numbers],
            ['words' => 'A warning score of your hospital is signed', 'ok' => $score, 'note' => $score ? 'Yes' : 'None. The ward keeps its own paper'],
        ];
    }

    /**
     * @param  Collection<array-key, string>  $names
     * @return list<array<string, mixed>>
     */
    private function talks(WardPilot $p, Collection $names, Country $country, StaffMember $me): array
    {
        $tasks = $this->tasks($p, $names, $country, $me);

        return array_values(PilotTalk::query()->where('pilot_id', $p->id)->orderByDesc('created_at')->orderByDesc('id')->limit(80)->get()->map(fn (PilotTalk $t): array => ['id' => $t->id, 'day' => $t->day, 'at' => $this->time($t->created_at, $country), 'by' => (string) $names->get($t->made_by), 'people' => array_map(fn (string $m): string => (string) $names->get($m), $t->people), 'minutes' => (int) ceil($t->seconds / 60), 'go' => $t->go, 'words' => $t->words,
            'points' => array_map(fn (array $x): array => [...$x, 'task' => $tasks[$x['key']] ?? null], $t->points)])->all());
    }

    /**
     * @param  Collection<array-key, string>  $names
     * @return list<array<string, mixed>>
     */
    private function charts(WardPilot $p, Collection $names, Country $country, StaffMember $me): array
    {
        $charts = $this->state->charts($p);
        $answers = $this->state->answers(array_values($charts->map(fn (PilotChart $c): string => $c->id)->all()))->groupBy('chart_id');

        return array_values($charts->map(fn (PilotChart $c): array => $this->line($c, $answers->get($c->id) ?? new Collection, $p, $names, $country, $me)['chart'])->sortBy(fn (array $c): int => $c['care'] > 0 ? 0 : ($c['open'] > 0 ? 1 : 2))->all());
    }

    /**
     * @param  Collection<int, PilotAnswer>  $answers
     * @param  Collection<array-key, string>  $names
     * @return array{chart: array<string, mixed>, rows: list<array{line: int, kind: string, words: string, state: string, ours: ?array{kind: string, words: string, value: string, at: ?int}, theirs: ?array{kind: string, words: string, value: string, at: ?int}, minutes: ?int, answer: ?PilotAnswer, open: bool, waits: bool}>, ids: array<int, list<string>>}
     */
    private function line(PilotChart $c, Collection $answers, WardPilot $p, Collection $names, Country $country, StaffMember $me): array
    {
        $rows = $this->state->told($c, $answers, $p);
        $n = fn (callable $of): int => count(array_filter($rows, $of));
        $ids = [];
        $answers->each(function (PilotAnswer $a) use (&$ids): void {
            $ids[$a->line][] = "a{$a->id}";
        });

        return ['rows' => $rows, 'ids' => $ids, 'chart' => ['id' => $c->id, 'name' => Stay::query()->with(['patient' => fn ($q) => $q->withoutGlobalScope('real')])->findOrFail($c->stay_id)->patient->name(), 'bed' => $this->bed($c->stay_id, $p), 'day' => $c->day, 'picked' => $c->picked, 'same' => $n(fn (array $r): bool => $r['state'] === 'same'), 'all' => count($rows),
            'open' => $n(fn (array $r): bool => $r['open']), 'care' => $n(fn (array $r): bool => $r['waits']), 'by' => (string) $names->get($c->made_by), 'at' => $this->time($c->created_at, $country), 'mine' => $c->made_by === $me->id]];
    }

    /**
     * @param  Collection<array-key, string>  $names
     * @return array<string, array<string, mixed>> By the line that it belongs to
     */
    private function tasks(WardPilot $p, Collection $names, Country $country, StaffMember $me): array
    {
        $today = $country->today()->toDateString();
        $alone = PolicyReport::alone($me);

        return QualityTask::query()->where('pilot_id', $p->id)->get()->mapWithKeys(fn (QualityTask $t): array => [(string) $t->line => ['id' => $t->id, 'title' => $t->title, 'who' => (string) $names->get($t->for_id), 'due' => $t->due_on, 'late' => $t->done_at === null && $t->due_on < $today, 'state' => $t->done_at === null ? 'open' : ($t->look === 'wait' ? 'look' : 'fine'),
            'mayLook' => $t->look === 'wait' && $me->may(Ability::RunPilot) && ($alone || $t->done_by !== $me->id)]])->all();
    }

    /**
     * @param  list<string>  $ids
     * @param  array<string, array<string, mixed>>  $tasks
     * @return ?array<string, mixed>
     */
    private function taskOf(array $ids, array $tasks): ?array
    {
        $id = array_find($ids, fn (string $i): bool => isset($tasks[$i]));

        return $id === null ? null : $tasks[$id];
    }

    /**
     * @param  ?array{kind: string, words: string, value: string, at: ?int}  $i
     * @return ?array{value: string, at: ?string}
     */
    private function side(?array $i, Country $country): ?array
    {
        return $i === null ? null : ['value' => $i['value'], 'at' => $i['at'] === null ? null : Carbon::createFromTimestamp($i['at'])->setTimezone($country->timezone)->format('H:i')];
    }

    private function bed(string $stay, WardPilot $p): ?string
    {
        $bed = BedTime::query()->where('stay_id', $stay)->whereIn('bed_id', Bed::query()->where('ward_id', $p->ward_id)->select('id'))->orderByDesc('from_at')->value('bed_id');

        return $bed === null ? null : (string) Bed::query()->whereKey($bed)->value('name');
    }

    /** @return list<array{id: string, name: string}> */
    private function people(Ability $as): array
    {
        return $this->pairs(StaffMember::query()->where('status', 'active')->orderBy('id')->get()->toBase()->filter(fn (StaffMember $m): bool => $m->may($as))->sortBy('name'));
    }

    /**
     * @param  Collection<int, Ward>|Collection<int, StaffMember>  $of
     * @return list<array{id: string, name: string}>
     */
    private function pairs(Collection $of): array
    {
        return array_values($of->map(fn (Ward|StaffMember $m): array => ['id' => $m->id, 'name' => $m->name])->all());
    }

    /** @return Collection<array-key, string> */
    private function names(): Collection
    {
        return StaffMember::query()->pluck('name', 'id')->toBase();
    }

    private function time(Carbon $at, Country $country): string
    {
        return $at->copy()->setTimezone($country->timezone)->format('Y-m-d H:i');
    }
}
