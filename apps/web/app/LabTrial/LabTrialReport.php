<?php

declare(strict_types=1);

namespace App\LabTrial;

use App\Access\Ability;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Lab\LabPlace;
use App\Lab\LabResult;
use App\Lab\LabTest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** Two systems side by side, test by test and day by day. Tubes have their number here, never the name of a patient. */
final readonly class LabTrialReport
{
    public function __construct(private LabTrialRules $rules, private TrialState $state, private LabTrialDesk $desk) {}

    /** The one that runs, or else the newest one. */
    public function trial(): ?LabTrial
    {
        return $this->desk->running() ?? LabTrial::query()->orderByDesc('created_at')->orderByDesc('id')->first();
    }

    /** For the menu: differences that nobody has settled. */
    public function waiting(): int
    {
        $trial = $this->desk->running();

        return $trial === null ? 0 : LabTrialRow::query()->where(['trial_id' => $trial->id, 'open' => true])->whereNotIn('state', ['ours', 'theirs'])->count();
    }

    /** @return array<string, mixed> */
    public function page(Centre $centre, StaffMember $me): array
    {
        $trial = $this->trial();
        $country = Country::of($centre->country);
        $values = $this->values($me);
        $over = $trial === null || $trial->stopped_at !== null || $trial->ended_at !== null;

        return [
            'trial' => $trial === null ? null : $this->head($trial, $country), 'today' => $today = $country->today()->toDateString(), 'values' => $values,
            'tests' => $trial === null ? [] : $this->tests($trial, $today, $country),
            'rows' => $trial === null ? [] : $this->rows($trial, $values, $country, $me), 'most' => $this->rules->mostRows,
            'days' => $trial === null ? [] : $this->days($trial),
            // To begin a new one.
            'choice' => ! $over || ! $me->may(Ability::KeepLab) ? [] : array_values(LabTest::query()->where('active', true)->whereNotNull('parts')->whereIn('lab_id', LabPlace::query()->where('own', true)->select('id'))->orderBy('name')->get()->map(fn (LabTest $t): array => ['id' => $t->id, 'name' => $t->name])->all()),
            'may' => ['keep' => $me->may(Ability::KeepLab), 'work' => $values, 'answer' => $me->may(Ability::ReleaseResults), 'sign' => $me->may(Ability::SignLabTrial), 'doctor' => $me->may(Ability::SignResults), 'joint' => $me->may(Ability::SeeSwitching)],
        ];
    }

    /** @return array<string, mixed> All that stands in the program, for the folder of the laboratory */
    public function paper(LabTrial $trial, Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $names = StaffMember::query()->pluck('name', 'id');
        $tests = LabTest::query()->pluck('name', 'id');
        $rows = LabTrialRow::query()->where('trial_id', $trial->id)->get(['id', 'centre_id', 'test_id', 'code', 'day']);
        $codes = $rows->keyBy('id');

        return [
            'trial' => $this->head($trial, $country), 'tests' => $this->tests($trial, $country->today()->toDateString(), $country), 'days' => $this->days($trial),
            'answers' => array_values(LabTrialAnswer::query()->whereIn('row_id', $rows->modelKeys())->orderBy('id')->get()->map(fn (LabTrialAnswer $a): array => ['id' => $a->id, 'code' => (string) $codes->get($a->row_id)?->code, 'test' => (string) $tests->get((string) $codes->get($a->row_id)?->test_id), 'state' => $a->state, 'care' => $a->care, 'reason' => $a->reason, 'words' => $this->values($me) ? (string) $a->words : '', 'by' => (string) $names->get($a->made_by), 'at' => $this->at($a->created_at, $country)])->all()),
            'limits' => array_values(LabTrialLimit::query()->whereIn('test_id', $this->desk->tests($trial))->orderBy('id')->get()->map(fn (LabTrialLimit $l): array => ['id' => $l->id, 'test' => (string) $tests->get($l->test_id), 'part' => $this->part($l->test_id, $l->part), 'kind' => $l->kind, 'amount' => $l->amount, 'source' => $l->source, 'by' => (string) $names->get($l->made_by), 'at' => $this->at($l->created_at, $country)])->all()),
        ];
    }

    /** @return ?array<string, mixed> Counted, for the page that joins the laboratory and the claims */
    public function short(Centre $centre): ?array
    {
        $trial = $this->trial();

        if ($trial === null) {
            return null;
        }

        $country = Country::of($centre->country);
        $tests = $this->tests($trial, $country->today()->toDateString(), $country);

        return ['trial' => $this->head($trial, $country), 'tests' => array_map(fn (array $t): array => array_diff_key($t, ['limits' => 0, 'signs' => 0, 'print' => 0, 'parts' => 0]), $tests), 'days' => $this->days($trial)];
    }

    /** @return list<string> Tests whose results still come from the other system. For whoever orders */
    public function elsewhere(): array
    {
        $ids = LabTrialTest::query()->where('open', false)->distinct()->pluck('test_id')->all();

        return array_values(LabTest::query()->whereKey($ids)->where('active', true)->orderBy('name')->get()->filter(fn (LabTest $t): bool => $this->state->holds($t->id))->map(fn (LabTest $t): string => $t->name)->all());
    }

    /** @return array<string, mixed> */
    private function head(LabTrial $t, Country $country): array
    {
        $names = StaffMember::query()->whereKey(array_filter([$t->made_by, $t->ended_by, $t->stopped_by]))->pluck('name', 'id');
        $today = $country->today();
        $from = Carbon::parse($t->from_on, $country->timezone);

        return [
            'id' => $t->id, 'system' => $t->system, 'from' => $t->from_on, 'to' => $t->to_on, 'least' => $t->least, 'by' => (string) $names->get($t->made_by), 'days' => $many = (int) $from->diffInDays(Carbon::parse($t->to_on, $country->timezone)) + 1,
            'day' => max(0, min($many, (int) $from->diffInDays($today, false) + 1)), 'over' => $today->toDateString() > $t->to_on,
            'ended' => $t->ended_at === null ? null : ['at' => $this->at($t->ended_at, $country), 'by' => (string) $names->get((string) $t->ended_by)],
            'stopped' => $t->stopped_at === null ? null : ['at' => $this->at($t->stopped_at, $country), 'by' => (string) $names->get((string) $t->stopped_by), 'why' => (string) $t->why],
        ];
    }

    /** @return list<array<string, mixed>> */
    private function tests(LabTrial $trial, string $today, Country $country): array
    {
        $names = StaffMember::query()->pluck('name', 'id');
        $counts = LabTrialRow::query()->toBase()->where('trial_id', $trial->id)->groupBy('test_id', 'state')->selectRaw('test_id, state, count(*) as n, count(*) filter (where open) as open, count(*) filter (where open and care) as care')->get()->groupBy('test_id');
        $order = ['changed' => 0, 'doctor' => 1, 'ready' => 1, 'running' => 2, 'signed' => 3];

        return array_values(LabTest::query()->whereKey($this->desk->tests($trial))->orderBy('name')->get()->map(function (LabTest $t) use ($trial, $today, $country, $counts, $names): array {
            $some = $counts->get($t->id) ?? collect();
            $n = fn (string ...$states): int => (int) $some->whereIn('state', $states)->sum('n');
            $limits = $this->state->limits($t->id);
            [$quality, $doctor] = [$this->state->last($trial, $t, 'quality'), $this->state->last($trial, $t, 'doctor')];
            $print = $this->state->print($t, true);
            $signed = $this->state->signed($trial, $t);
            $missing = $this->state->missing($trial, $t, $today);
            $same = $n('same', 'round', 'within');
            $both = $same + $n('differs');

            return [
                'id' => $t->id, 'name' => $t->name, 'print' => $print, 'same' => $n('same'), 'round' => $n('round'), 'within' => $n('within'), 'differs' => $n('differs'), 'ours' => $n('ours'), 'theirs' => $n('theirs'),
                'open' => (int) $some->sum('open'), 'care' => (int) $some->sum('care'), 'both' => $both, 'percent' => $both === 0 ? null : (int) floor(100 * $same / $both), 'many' => $this->state->many($trial, $t), 'missing' => $missing, 'pathologist' => $t->signer === 'pathologist',
                'state' => match (true) {
                    $signed => 'signed',
                    $quality?->print === $print => 'doctor',
                    // Signed once, and then somebody changed the test, its machine or its method.
                    $quality !== null => $missing === [] || $trial->ended_at !== null ? 'changed' : 'running',
                    default => $missing === [] ? 'ready' : 'running',
                },
                'gone' => $quality !== null && $quality->print !== $print,
                'parts' => array_map(fn (array $p): array => ['key' => $p['key'], 'name' => $p['name']], $t->parts ?? []),
                'limits' => array_values(array_map(fn (array $p): array => ['part' => $p['key'], 'name' => $p['name'], 'unit' => $p['unit'], 'kind' => $limits[$p['key']]['kind'] ?? 'same', 'amount' => $limits[$p['key']]['amount'] ?? '', 'source' => $limits[$p['key']]['source'] ?? '', 'by' => (string) $names->get($limits[$p['key']]['by'] ?? '')], array_filter($t->parts ?? [], fn (array $p): bool => $p['kind'] === 'number'))),
                'signs' => array_values(array_map(fn (LabTrialSign $s): array => ['kind' => $s->kind, 'name' => $s->name, 'at' => $this->at($s->created_at, $country), 'many' => $s->many, 'words' => (string) $s->words, 'again' => $s->again, 'counts' => $s->print === $print], array_filter([$quality, $doctor]))),
            ];
        })->sortBy(fn (array $t): array => [$t['care'] > 0 ? 0 : 1, $order[$t['state']], $t['name']])->all());
    }

    /** @return list<array<string, mixed>> What could change the care stands on top, then all that is open */
    private function rows(LabTrial $trial, bool $values, Country $country, StaffMember $me): array
    {
        $rows = LabTrialRow::query()->where('trial_id', $trial->id)->where('state', '<>', 'off')->orderByRaw("(open and care) desc, open desc, (state = 'differs') desc, updated_at desc, id")->limit($this->rules->mostRows)->get();
        $tests = LabTest::query()->whereKey($rows->pluck('test_id')->unique()->all())->get()->keyBy('id');
        $says = LabTrialSay::query()->whereKey($rows->pluck('say_id')->filter()->all())->get()->keyBy('id');
        $results = LabResult::query()->whereKey($rows->pluck('result_id')->filter()->all())->get()->keyBy('id');
        $names = StaffMember::query()->pluck('name', 'id');
        /** @var Collection<array-key, LabTrialAnswer> $answers */
        $answers = LabTrialAnswer::query()->whereIn('row_id', $rows->modelKeys())->orderBy('id')->get()->keyBy('row_id');

        return array_values($rows->map(function (LabTrialRow $r) use ($tests, $says, $results, $names, $answers, $values, $country, $me): array {
            $test = $tests->get($r->test_id);
            $say = $says->get((int) $r->say_id);
            $result = $results->get((string) $r->result_id);
            $answer = $r->reason === null ? null : $answers->get($r->id);
            $their = array_column($say->values ?? [], null, 'key');
            $our = array_column($result->values ?? [], null, 'key');

            return [
                'id' => $r->id, 'test' => (string) $test?->name, 'testId' => $r->test_id, 'code' => $r->code, 'state' => $r->state, 'care' => $r->care, 'open' => $r->open, 'day' => $r->day, 'seen' => LabTrialDesk::seen($r), 'workId' => $values ? $r->work_id : null,
                // Whoever types the other side by hand does not see ours first, else everybody copies.
                'values' => ! $values || $r->state === 'ours' ? [] : array_map(fn (array $p): array => ['key' => $p['key'], 'name' => $p['name'], 'unit' => $p['unit'], 'ours' => $our[$p['key']]['value'] ?? '', 'theirs' => $their[$p['key']]['value'] ?? '', 'theirUnit' => $their[$p['key']]['unit'] ?? '', 'flag' => $our[$p['key']]['flag'] ?? '', 'off' => $r->offs[$p['key']] ?? ''], $test->parts ?? []),
                'parts' => ! $values || $r->state !== 'ours' ? [] : array_map(fn (array $p): array => ['key' => $p['key'], 'name' => $p['name'], 'unit' => $p['unit'], 'kind' => $p['kind'], 'words' => array_column($p['words'], 'word')], $test->parts ?? []),
                'way' => $say->way ?? '', 'typedBy' => $result === null ? '' : (string) $names->get($result->typed_by), 'mine' => $result?->typed_by === $me->id,
                'answer' => $answer === null ? null : ['reason' => $answer->reason, 'words' => $values ? (string) $answer->words : '', 'by' => (string) $names->get($answer->made_by), 'at' => $this->at($answer->created_at, $country)],
            ];
        })->all());
    }

    /** @return list<array{day: string, same: int, differs: int, one: int}> */
    private function days(LabTrial $trial): array
    {
        return array_values(LabTrialRow::query()->toBase()->where('trial_id', $trial->id)->where('state', '<>', 'off')->groupBy('day')->orderBy('day')->selectRaw("day, count(*) filter (where state in ('same', 'round', 'within')) as same, count(*) filter (where state = 'differs') as differs, count(*) filter (where state in ('ours', 'theirs')) as one")->get()
            ->map(fn (object $d): array => ['day' => (string) $d->day, 'same' => (int) $d->same, 'differs' => (int) $d->differs, 'one' => (int) $d->one])->all());
    }

    private function values(StaffMember $me): bool
    {
        return $me->may(Ability::TypeResults) || $me->may(Ability::ReleaseResults);
    }

    private function part(string $test, string $key): string
    {
        return (string) (array_column(LabTest::query()->find($test)->parts ?? [], 'name', 'key')[$key] ?? '');
    }

    private function at(Carbon $at, Country $country): string
    {
        return $at->copy()->setTimezone($country->timezone)->format('Y-m-d H:i');
    }
}
