<?php

declare(strict_types=1);

namespace App\Lab;

use App\Access\Ability;
use App\Activity\ActivityLog;
use App\Booking\CareLink;
use App\Care\CareBook;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Collecting\OutsideResults;
use App\Country\Country;
use App\FollowUps\ResultHands;
use App\LabMachines\LinkDesk;
use App\LabMachines\TalkReport;
use App\LabQuality\FixDesk;
use App\LabQuality\MethodReport;
use App\LabTrial\TrialState;
use App\Patients\Patient;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** The list of work in the laboratory, one result, and what waits for the doctor who asked. */
final readonly class BenchReport
{
    private const int DAYS = 14;

    public function __construct(private LabRules $rules, private MachineDesk $machines, private LabBench $bench, private ValueReader $reader, private ActivityLog $log, private Signatures $signatures, private SignReport $signs, private ResultHands $hands) {}

    /** Is there anything to do here at all? A centre without an own laboratory does not see the menu. */
    public function isUsed(): bool
    {
        return LabPlace::query()->where(['own' => true, 'active' => true])->exists();
    }

    /** For the menu of the laboratory. */
    public function waiting(): int
    {
        return $this->open()->count();
    }

    /**
     * Results that this person asked for and has not read, and results of others that nobody has read for some days.
     *
     * @param  list<string>  $for  Colleagues for whom this person stands in
     */
    public function unread(StaffMember $me, array $for = []): int
    {
        return $this->mail($me, $for)->count();
    }

    /** @return array<string, mixed> */
    public function board(Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $names = StaffMember::query()->pluck('name', 'id');
        $machines = LabMachine::query()->orderBy('name')->get()->map(fn (LabMachine $m): array => $this->machine($m, $country))->all();
        $states = array_column($machines, 'state', 'id');
        $rows = $this->open()->with(['patient' => fn ($q) => $q->withoutGlobalScope('real'), 'sample'])
            ->orderByRaw("call = 'open' desc, doubt desc, urgent desc, due_at < now() desc nulls last, came_at")->limit(300)->get()
            ->map(fn (LabWork $w): array => $this->row($w, $names->all(), $country, $states))->all();
        $n = $this->open()->toBase()->selectRaw("count(*) filter (where state = 'todo') as todo, count(*) filter (where state = 'typed') as typed, count(*) filter (where call = 'open') as calls, count(*) filter (where doubt) as doubts, count(*) filter (where state in ('todo', 'typed') and due_at < now()) as late")->first();
        $since = now()->subDays(30);
        $middle = LabWork::query()->toBase()->where('outside', false)->where('first_out_at', '>=', $since)->selectRaw('percentile_disc(0.5) within group (order by extract(epoch from first_out_at - came_at) / 60) as minutes, count(*) as n')->first();
        $told = LabWork::query()->toBase()->where('called_at', '>=', $since)->whereNotNull('released_at')->selectRaw('percentile_disc(0.5) within group (order by extract(epoch from called_at - released_at) / 60) as minutes, count(*) as n')->first();

        return [
            'now' => $this->time(now(), $country), 'rows' => array_values($rows), 'machines' => array_values($machines),
            'numbers' => ['todo' => (int) ($n->todo ?? 0), 'typed' => (int) ($n->typed ?? 0), 'calls' => (int) ($n->calls ?? 0), 'doubts' => (int) ($n->doubts ?? 0), 'late' => (int) ($n->late ?? 0), 'minutes' => isset($middle->minutes) ? (int) round((float) $middle->minutes) : null, 'told' => isset($told->minutes) ? (int) round((float) $told->minutes) : null],
            'days' => $this->days($country), 'may' => ['type' => $me->may(Ability::TypeResults), 'release' => $me->may(Ability::ReleaseResults), 'setUp' => $me->may(Ability::SetUpLab)],
            // Methods that this person has not read. Null: not here.
            'methods' => app(FixDesk::class)->on($centre) ? app(MethodReport::class)->unread($centre, $me) : null,
            // Machines that send by themselves. Null: not here.
            'talk' => app(LinkDesk::class)->on($centre) ? app(TalkReport::class)->short($country) : null,
            'missing' => LabTest::query()->whereNull('parts')->where('active', true)->whereIn('lab_id', LabPlace::query()->where(['own' => true, 'active' => true])->select('id'))->count(),
        ];
    }

    /**
     * @param  bool  $letter  The page of the care team: only what is released
     * @return array<string, mixed>
     */
    public function work(LabWork $work, Centre $centre, StaffMember $me, bool $letter = false): array
    {
        $country = Country::of($centre->country);
        $names = StaffMember::query()->pluck('name', 'id')->all();
        $patient = $this->bench->person($work);
        $this->log->centreOnce($me, 'lab.result', ['person' => $patient->name()], $patient->id);
        $sample = LabSample::query()->with(['order', 'lab'])->findOrFail($work->sample_id);
        $test = LabTest::query()->findOrFail($work->test_id);
        $machine = $test->machine_id === null ? null : LabMachine::query()->find($test->machine_id);
        $inLab = $me->may(Ability::TypeResults) || $me->may(Ability::ReleaseResults);
        $versions = LabResult::query()->where('work_id', $work->id)->orderByDesc('version')->get();
        // Whoever releases alone types it again, and must not see the first time.
        $blind = $work->state === 'typed' && $work->typed_by === $me->id && $me->may(Ability::ReleaseResults) && $this->bench->isAlone($me);
        $shown = $versions->when($letter || ! $inLab, fn ($c) => $c->filter(fn (LabResult $r): bool => $work->released_id !== null && $r->version <= ($versions->firstWhere('id', $work->released_id)->version ?? 0)));
        $on = $sample->taken_at ?? $work->came_at;
        $signing = $this->signatures->on($centre);
        $pathologist = $me->may(Ability::SignResults);
        // Without the switch a second person releases, as before.
        $needs = $signing && ! $work->outside && $test->signer === 'pathologist';
        $signs = LabSign::query()->where('work_id', $work->id)->orderBy('created_at')->orderBy('id')->get();
        $alone = $signing && $work->state === 'typed' && ! $blind ? array_values(array_diff($this->signs->why(collect([$work]), $me)[$work->id] ?? [], ['alone', 'mine'])) : [];

        return [
            'row' => $this->row($work->setRelation('patient', $patient)->setRelation('sample', $sample), $names, $country, $machine === null ? [] : [$machine->id => $this->machines->state($machine, $this->machines->last($machine))]),
            'born' => $patient->birth_date, 'sex' => $patient->sex, 'reason' => $sample->order->about['reason'], 'taken' => $sample->taken_at === null ? null : $this->time($sample->taken_at, $country),
            'machine' => $machine === null ? null : $this->machine($machine, $country), 'lab' => $sample->lab->name,
            'parts' => array_map(fn (array $p): array => ['key' => $p['key'], 'name' => $p['name'], 'unit' => $p['unit'], 'kind' => $p['kind'], 'words' => array_column($p['words'], 'word'), 'low' => ($r = $this->reader->range($p, $patient, $on))['low'] ?? '', 'high' => $r['high'] ?? '', 'none' => $p['kind'] === 'number' && $r === null], $test->parts ?? []),
            'versions' => array_values($shown->map(fn (LabResult $r): array => ['id' => $r->id, 'version' => $r->version, 'values' => $blind && $r->id === $work->result_id ? [] : $r->values, 'words' => $blind && $r->id === $work->result_id ? '' : (string) $r->words, 'reason' => (string) $r->reason, 'by' => (string) ($names[$r->typed_by] ?? ''), 'at' => $this->time($r->created_at, $country), 'counts' => $r->id === $work->released_id, 'paper' => $work->outside ? app(OutsideResults::class)->of($r->id) : null])->all()),
            'signs' => array_values($signs->map(fn (LabSign $s): array => ['id' => $s->id, 'kind' => $s->kind, 'words' => (string) $s->words, 'name' => $s->name, 'paper' => (string) $s->paper, 'pathologist' => $s->pathologist, 'at' => $this->time($s->created_at, $country), 'counts' => $s->result_id === $work->released_id])->all()),
            'methods' => app(FixDesk::class)->on($centre) && $inLab ? app(MethodReport::class)->forTest($work->test_id, $centre, $me) : [],
            // The other system leads for this test: its name. Null: ours does.
            'trial' => $inLab && ! $letter && ! $work->outside && $work->released_id === null && app(TrialState::class)->holds($work->test_id) ? app(TrialState::class)->trialOf($work->test_id)?->system : null,
            'needs' => $needs, 'look' => array_map(fn (string $k): string => $this->rules->alone[$k], $alone), 'phrases' => $signing && $me->may(Ability::ReleaseResults) && ! $letter ? $this->signs->phrases() : [],
            'before' => $this->before($work, $patient, $country), 'advice' => (string) $work->advice, 'blind' => $blind,
            'lines' => array_values(LabResultLine::query()->where('work_id', $work->id)->orderByDesc('id')->get()->map(fn (LabResultLine $l): array => ['id' => $l->id, 'words' => $l->words, 'by' => $l->actor, 'at' => $this->time($l->created_at, $country)])->all()),
            'hands' => $this->hands->story($work, $country),
            'talk' => $inLab && ! $letter && ! $blind && app(LinkDesk::class)->on($centre) ? app(TalkReport::class)->forWork($work, $me, $country) : null,
            'doctors' => $work->call === 'open' ? $this->doctors($work->ordered_by) : [],
            'may' => [
                'type' => $me->may(Ability::TypeResults), 'release' => $me->may(Ability::ReleaseResults) && ($work->typed_by !== $me->id || $blind), 'tell' => $inLab, 'sure' => $me->may(Ability::ReleaseResults),
                'comment' => $signing && $me->may(Ability::ReleaseResults), 'sign' => $signing && $pathologist, 'later' => $signing && $pathologist && $work->sign === 'open' && $work->state === 'out' && $versions->firstWhere('id', $work->released_id)?->typed_by !== $me->id,
                'read' => $me->may(Ability::OrderTests), 'show' => $me->may(Ability::ShowResults), 'machines' => $inLab,
            ],
        ];
    }

    /** @return list<array<string, mixed>> For the page of tests: what the care team has to read */
    public function letters(Centre $centre, StaffMember $me): array
    {
        $names = StaffMember::query()->pluck('name', 'id')->all();
        $country = Country::of($centre->country);

        return array_values($this->mail($me)->with(['patient' => fn ($q) => $q->withoutGlobalScope('real'), 'sample'])->orderByRaw("call = 'open' desc, urgent desc, flag <> '' desc, released_at")->limit(60)->get()->map(fn (LabWork $w): array => $this->row($w, $names, $country, []))->all());
    }

    /**
     * @param  list<string>  $files
     * @return list<array<string, mixed>> Released results of one patient, new ones first
     */
    public function results(array $files, Country $country): array
    {
        $names = StaffMember::query()->pluck('name', 'id')->all();

        return array_values(LabWork::query()->with(['patient' => fn ($q) => $q->withoutGlobalScope('real'), 'sample'])->whereIn('patient_id', $files)->whereNotNull('released_id')->orderByDesc('released_at')->limit(100)->get()->map(fn (LabWork $w): array => $this->row($w, $names, $country, []))->all());
    }

    /** @return array<string, mixed> Checks of the machines, and what they measured */
    public function machinePage(Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $names = StaffMember::query()->pluck('name', 'id');

        return [
            'machines' => array_values(LabMachine::query()->orderByDesc('active')->orderBy('name')->get()->map(function (LabMachine $m) use ($country, $names): array {
                $checks = LabMachineCheck::query()->where('machine_id', $m->id)->orderByDesc('id')->limit(30)->get();
                $good = $checks->where('kind', 'check')->reverse()->values();

                return [
                    ...$this->machine($m, $country),
                    'levels' => $m->levels, 'hours' => $m->hours, 'active' => $m->active,
                    'checks' => array_values($checks->take(8)->map(fn (LabMachineCheck $c): array => ['id' => $c->id, 'kind' => $c->kind, 'ok' => $c->ok, 'values' => $c->values, 'words' => (string) $c->words, 'by' => (string) $names->get($c->done_by), 'at' => $this->time($c->created_at, $country)])->all()),
                    'trend' => array_map(fn (array $l): array => ['key' => $l['key'], 'labels' => array_values($good->filter(fn (LabMachineCheck $c): bool => in_array($l['key'], array_column($c->values, 'key'), true))->map(fn (LabMachineCheck $c): string => $c->created_at->copy()->setTimezone($country->timezone)->format('j M'))->all()),
                        'values' => array_values($good->flatMap(fn (LabMachineCheck $c): array => array_map(fn (array $v): float => (float) ltrim($v['value'], '<>'), array_values(array_filter($c->values, fn (array $v): bool => $v['key'] === $l['key']))))->all())], $m->levels),
                ];
            })->all()),
            'may' => ['check' => $me->may(Ability::TypeResults) || $me->may(Ability::ReleaseResults), 'setUp' => $me->may(Ability::SetUpLab)],
        ];
    }

    /**
     * For the patient. A result that is in doubt or being corrected says only that.
     *
     * @return list<array<string, mixed>>
     */
    public function mine(CareLink $link, Patient $patient, Centre $centre, Country $country): array
    {
        $names = StaffMember::query()->pluck('name', 'id');

        return array_values(LabWork::query()->whereIn('patient_id', CareBook::files($patient))->whereNotNull('shown_id')->orderByDesc('shown_at')->limit(30)->get()->map(function (LabWork $w) use ($link, $centre, $country, $names): array {
            $again = $w->doubt || $w->state !== 'out' || $w->shown_id !== $w->released_id;
            $result = $again ? null : LabResult::query()->findOrFail($w->shown_id);

            return [
                'id' => $w->id, 'who' => $link->person->first_name, 'centre' => $centre->name, 'test' => $w->test, 'day' => $w->shown_at?->copy()->setTimezone($country->timezone)->toDateString(), 'again' => $again,
                'advice' => $again ? '' : (string) $w->advice, 'by' => (string) $names->get((string) $w->shown_by),
                'values' => $result === null ? [] : array_map(fn (array $v): array => ['name' => $v['name'], 'value' => $v['value'], 'unit' => $v['unit'], 'low' => $v['low'], 'high' => $v['high']], $result->values),
            ];
        })->all());
    }

    /** @return Builder<LabWork> */
    private function open(): Builder
    {
        // What another laboratory does has a list of its own. But a call that cannot wait stands here too.
        return LabWork::query()->where(fn (Builder $q) => $q->where(fn (Builder $q) => $q->where('outside', false)->whereIn('state', ['todo', 'typed']))->orWhere('call', 'open')->orWhere('doubt', true)->orWhere('sign', 'open'));
    }

    /**
     * @param  list<string>  $for  Colleagues for whom this person stands in
     * @return Builder<LabWork>
     */
    public function mail(StaffMember $me, array $for = []): Builder
    {
        return LabWork::query()->whereNotNull('released_id')->whereNull('seen_at')->where(fn (Builder $q) => $q->whereIn('ordered_by', [$me->id, ...$for])->orWhere(fn (Builder $q) => $q->where(['call' => 'open', 'holder_id' => $me->id]))->orWhere('released_at', '<', now()->subDays($this->rules->readDays))
            ->orWhere(fn (Builder $q) => $q->where('call', 'open')->where('released_at', '<', now()->subMinutes($this->rules->callMinutes)))
            // The person who asked has left.
            ->orWhereNotIn('ordered_by', StaffMember::query()->where('status', 'active')->select('id')));
    }

    /**
     * @param  array<string, string>  $names
     * @param  array<string, string>  $machines  State of each machine
     * @return array<string, mixed>
     */
    private function row(LabWork $w, array $names, Country $country, array $machines): array
    {
        return [
            'id' => $w->id, 'sampleId' => $w->sample_id, 'patientId' => $w->patient->merged_into ?? $w->patient_id, 'patient' => $w->patient->name(), 'file' => $w->patient->file_number, 'test' => $w->test, 'tube' => $w->sample->tube, 'code' => (string) $w->sample->code, 'sticker' => $w->sample->sticker,
            'urgent' => $w->urgent, 'careful' => $w->careful, 'outside' => $w->outside, 'state' => $w->state, 'version' => $w->version, 'came' => $this->time($w->came_at, $country), 'waits' => (int) $w->came_at->diffInMinutes($w->first_out_at ?? now()), 'due' => $w->due_at === null ? null : $this->time($w->due_at, $country),
            'late' => in_array($w->state, ['todo', 'typed'], true) && $w->due_at?->isPast() === true, 'held' => $w->state === 'todo' && $w->machine_id !== null && in_array($machines[$w->machine_id] ?? 'ready', ['bad', 'closed', 'due'], true),
            'typedBy' => (string) ($names[(string) $w->typed_by] ?? ''), 'orderedBy' => (string) ($names[$w->ordered_by] ?? ''), 'out' => $w->released_at === null ? null : $this->time($w->released_at, $country), 'corrects' => $w->released_id !== null && $w->state !== 'out', 'corrected' => $w->released_id !== null && LabResult::query()->whereKey($w->released_id)->value('version') > 1,
            'flag' => $w->flag, 'call' => $w->call, 'sign' => $w->sign, 'raised' => $w->raised_at !== null && $w->call === 'open', 'holder' => $w->call === 'open' ? (string) ($names[(string) $w->holder_id] ?? '') : '', 'doubt' => $w->doubt, 'seen' => $w->seen_at === null ? null : $this->time($w->seen_at, $country).', '.($names[(string) $w->seen_by] ?? ''), 'shown' => $w->shown_id === null ? null : ($w->shown_id === $w->released_id ? 'yes' : 'old'),
        ];
    }

    /** @return array<string, mixed> */
    private function machine(LabMachine $m, Country $country): array
    {
        $last = $this->machines->last($m);
        $state = $this->machines->state($m, $last);

        return ['id' => $m->id, 'name' => $m->name, 'state' => $state, 'last' => $last === null ? null : $this->time($last->created_at, $country), 'until' => $last?->ok === true ? $this->time($last->created_at->copy()->addHours($m->hours), $country) : null, 'words' => $state === 'bad' && $last?->ok === true ? 'It sent a control outside the limits. Somebody has to look at it' : (string) $last?->words, 'waits' => LabWork::query()->where(['machine_id' => $m->id, 'state' => 'todo'])->count()];
    }

    /** @return ?array{at: string, values: list<array<string, string>>} The same test of the same person before: a big jump can be a mixed-up tube */
    private function before(LabWork $work, Patient $patient, Country $country): ?array
    {
        $old = LabWork::query()->whereIn('patient_id', CareBook::files($patient))->where('test_id', $work->test_id)->whereKeyNot($work->id)->whereNotNull('released_id')->where('came_at', '<', $work->came_at)->orderByDesc('came_at')->first();

        return $old === null ? null : ['at' => $this->time($old->came_at, $country), 'values' => LabResult::query()->findOrFail($old->released_id)->values];
    }

    /** @return list<array{name: string, phone: string}> Who asked first, then other doctors */
    private function doctors(string $first): array
    {
        $all = StaffMember::query()->where('status', 'active')->get()->filter(fn (StaffMember $m): bool => $m->id === $first || $m->may(Ability::ShowResults));

        return array_values($all->sortBy(fn (StaffMember $m): string => ($m->id === $first ? '0' : '1').$m->name)->map(fn (StaffMember $m): array => ['name' => $m->name, 'phone' => $m->phone])->all());
    }

    /** @return array{labels: list<string>, came: list<int>, out: list<int>} */
    private function days(Country $country): array
    {
        $from = Carbon::now($country->timezone)->startOfDay()->subDays(self::DAYS - 1);
        $came = $this->perDay('came_at', $from, $country);
        $out = $this->perDay('first_out_at', $from, $country);
        $days = array_map(fn (int $i): Carbon => $from->copy()->addDays($i), range(0, self::DAYS - 1));

        return ['labels' => array_map(fn (Carbon $d): string => $d->format('j M'), $days), 'came' => array_map(fn (Carbon $d): int => $came[$d->toDateString()] ?? 0, $days), 'out' => array_map(fn (Carbon $d): int => $out[$d->toDateString()] ?? 0, $days)];
    }

    /**
     * @param  'came_at'|'first_out_at'  $column
     * @return array<string, int>
     */
    private function perDay(string $column, Carbon $from, Country $country): array
    {
        $counts = [];

        foreach (DB::table('lab_works')->where('outside', false)->where($column, '>=', $from->copy()->utc())->pluck($column) as $at) {
            $day = Carbon::parse((string) $at)->setTimezone($country->timezone)->toDateString();
            $counts[$day] = ($counts[$day] ?? 0) + 1;
        }

        return $counts;
    }

    private function time(Carbon $at, Country $country): string
    {
        return $at->copy()->setTimezone($country->timezone)->format('Y-m-d H:i');
    }
}
