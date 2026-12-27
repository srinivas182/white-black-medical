<?php

declare(strict_types=1);

namespace App\Lab;

use App\Access\Ability;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Patients\Patient;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** The page of a pathologist: what waits for a name, which ones can be signed together, and why the others cannot. */
final readonly class SignReport
{
    private const int DAYS = 14;

    public function __construct(private LabRules $rules, private Signatures $signatures, private MachineDesk $machines) {}

    /** @return array<string, mixed> */
    public function page(Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $signs = $me->may(Ability::SignResults);
        $works = LabWork::query()->with(['patient' => fn ($q) => $q->withoutGlobalScope('real'), 'sample'])
            ->where(fn ($q) => $q->where(fn ($q) => $q->where('state', 'typed')->where('outside', false))->orWhere('call', 'open')->orWhere(fn ($q) => $q->where('sign', 'open')->where('state', 'out')))
            ->orderByRaw("call = 'open' desc, urgent desc, typed_at")->limit(200)->get();
        $names = StaffMember::query()->pluck('name', 'id');
        $tests = LabTest::query()->whereKey($works->pluck('test_id')->unique())->get()->keyBy('id');
        $typed = $works->where('state', 'typed')->values();
        $results = LabResult::query()->whereKey($works->map(fn (LabWork $w): ?string => $w->state === 'typed' ? $w->result_id : $w->released_id)->filter()->all())->get()->keyBy('id');
        $before = $this->before($typed);
        $why = $this->why($typed, $me, $results, $before, $tests);
        $row = function (LabWork $w) use ($names, $tests, $results, $before, $why, $signs): array {
            $result = $results->get((string) ($w->state === 'typed' ? $w->result_id : $w->released_id));
            $needs = $tests[$w->test_id]->signer === 'pathologist';
            $mine = in_array('mine', $why[$w->id] ?? [], true);

            return [
                'id' => $w->id, 'seen' => $w->version, 'testId' => $w->test_id, 'test' => $w->test, 'tube' => $w->sample->tube, 'code' => (string) $w->sample->code, 'sticker' => $w->sample->sticker, 'patient' => $w->patient->name(), 'born' => $w->patient->birth_date, 'urgent' => $w->urgent,
                'values' => $mine ? [] : ($result->values ?? []), 'before' => isset($before[$w->id]) ? array_column($before[$w->id]->values, 'value', 'key') : null, 'why' => $why[$w->id] ?? [], 'typedBy' => (string) $names->get((string) $w->typed_by), 'waits' => (int) ($w->typed_at ?? $w->came_at)->diffInMinutes(now()),
                'orderedBy' => (string) $names->get($w->ordered_by), 'out' => $w->released_at === null ? null : (int) $w->released_at->diffInMinutes(now()), 'raised' => $w->raised_at !== null, 'may' => $signs || ! $needs,
            ];
        };
        $since = now()->subDays(30);
        $middle = LabWork::query()->toBase()->where('released_at', '>=', $since)->whereNotNull('typed_at')->selectRaw('percentile_disc(0.5) within group (order by greatest(0, extract(epoch from released_at - typed_at)) / 60) as minutes')->value('minutes');
        $calls = LabWork::query()->toBase()->where('released_at', '>=', $since)->where('flag', 'call')->selectRaw('count(*) as n, count(*) filter (where called_at <= released_at + make_interval(mins => ?)) as good', [$this->rules->callMinutes])->first();

        return [
            'rows' => array_values($typed->map($row)->all()), 'calls' => array_values($works->where('call', 'open')->map($row)->all()), 'later' => array_values($works->filter(fn (LabWork $w): bool => $w->sign === 'open' && $w->state === 'out')->map($row)->all()),
            'reasons' => $this->rules->alone, 'most' => $this->rules->mostTogether, 'callMinutes' => $this->rules->callMinutes, 'phrases' => $this->phrases(), 'signs' => $signs,
            'numbers' => ['minutes' => $middle === null ? null : (int) round((float) $middle), 'calls' => (int) ($calls->n ?? 0), 'inTime' => (int) ($calls->good ?? 0)],
            'days' => $this->days($country),
        ];
    }

    /** @return list<array{id: string, title: string, words: string}> */
    public function phrases(): array
    {
        return array_values(LabPhrase::query()->where('gone', false)->orderBy('title')->limit(60)->get()->map(fn (LabPhrase $p): array => ['id' => $p->id, 'title' => $p->title, 'words' => $p->words])->all());
    }

    /**
     * @param  Collection<int, LabWork>  $works  All of them typed
     * @param  ?Collection<string, LabResult>  $results
     * @param  ?array<string, LabResult>  $before
     * @param  ?Collection<string, LabTest>  $tests
     * @return array<string, list<string>> Why each one has to be signed alone
     */
    public function why(Collection $works, StaffMember $me, ?Collection $results = null, ?array $before = null, ?Collection $tests = null): array
    {
        $results ??= LabResult::query()->whereKey($works->pluck('result_id')->all())->get()->keyBy('id');
        $before ??= $this->before($works);
        $tests ??= LabTest::query()->whereKey($works->pluck('test_id')->unique()->all())->get()->keyBy('id');
        $ready = LabMachine::query()->whereKey($works->pluck('machine_id')->filter()->unique()->all())->get()->mapWithKeys(fn (LabMachine $m): array => [$m->id => $this->machines->state($m, $this->machines->last($m)) === 'ready']);
        $why = [];

        foreach ($works as $w) {
            [$result, $test] = [$results->get((string) $w->result_id), $tests->get($w->test_id)];
            $why[$w->id] = $result === null || $test === null ? ['changed'] : $this->signatures->why($result, $test, $before[$w->id] ?? null, $w->machine_id === null || ($ready[$w->machine_id] ?? false), $me);
        }

        return $why;
    }

    /**
     * The last released result of the same test and person, also when two files were joined.
     *
     * @param  Collection<int, LabWork>  $works
     * @return array<string, LabResult> By the id of the work
     */
    private function before(Collection $works): array
    {
        if ($works->isEmpty()) {
            return [];
        }

        $files = Patient::query()->withoutGlobalScope('real')->whereKey($works->pluck('patient_id')->unique()->all())->get(['id', 'merged_into'])->mapWithKeys(fn (Patient $p): array => [$p->id => $p->merged_into ?? $p->id]);
        $joined = Patient::query()->withoutGlobalScope('real')->whereIn('merged_into', $files->unique()->values()->all())->get(['id', 'merged_into'])->mapWithKeys(fn (Patient $p): array => [$p->id => (string) $p->merged_into]);
        $all = $files->merge($joined)->merge($files->unique()->values()->mapWithKeys(fn (string $id): array => [$id => $id]));
        $old = LabWork::query()->whereIn('patient_id', $all->keys()->all())->whereIn('test_id', $works->pluck('test_id')->unique()->all())->whereNotNull('released_id')->orderByDesc('came_at')->get(['id', 'patient_id', 'test_id', 'released_id', 'came_at']);
        $pick = [];

        foreach ($works as $w) {
            $last = $old->first(fn (LabWork $o): bool => $o->id !== $w->id && $o->test_id === $w->test_id && $all->get($o->patient_id) === $all->get($w->patient_id) && $o->came_at->lt($w->came_at));
            $last === null || $pick[$w->id] = (string) $last->released_id;
        }

        $results = LabResult::query()->whereKey(array_values($pick))->get()->keyBy('id');

        return array_filter(array_map(fn (string $id): ?LabResult => $results->get($id), $pick));
    }

    /** @return array{labels: list<string>, alone: list<int>, together: list<int>} */
    private function days(Country $country): array
    {
        $from = Carbon::now($country->timezone)->startOfDay()->subDays(self::DAYS - 1);
        $rows = DB::table('lab_signs')->where('kind', 'sign')->where('created_at', '>=', $from->copy()->utc())->selectRaw('(created_at at time zone ?)::date as day, count(*) filter (where group_id is null) as alone, count(group_id) as together', [$country->timezone])->groupByRaw('1')->get()->keyBy('day');
        $days = array_map(fn (int $i): Carbon => $from->copy()->addDays($i), range(0, self::DAYS - 1));

        return ['labels' => array_map(fn (Carbon $d): string => $d->format('j M'), $days), 'alone' => array_map(fn (Carbon $d): int => (int) ($rows->get($d->toDateString())->alone ?? 0), $days), 'together' => array_map(fn (Carbon $d): int => (int) ($rows->get($d->toDateString())->together ?? 0), $days)];
    }
}
