<?php

declare(strict_types=1);

namespace App\LabMachines;

use App\Access\Ability;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Lab\LabMachine;
use App\Lab\LabResult;
use App\Lab\LabTest;
use App\Lab\LabWork;
use App\Lab\MachineDesk;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** What the machines say and what waits for a person. And how much typing it saves. */
final readonly class TalkReport
{
    private const int DAYS = 14;

    public function __construct(private LinkRules $rules, private LinkDesk $links, private MachineInbox $inbox) {}

    /** @return array{waits: int, silent: list<array{name: string, since: ?string}>, used: bool} For the page of the laboratory */
    public function short(Country $country): array
    {
        $links = $this->active();

        return [
            'used' => $links->isNotEmpty(), 'waits' => MachineSay::query()->where('state', 'wait')->count(),
            'silent' => array_values($links->filter(fn (MachineLink $l): bool => $this->links->state($l) === 'silent')->map(fn (MachineLink $l): array => ['name' => $this->names()[$l->machine_id] ?? '', 'since' => $l->beat_at === null ? null : $this->time($l->beat_at, $country)])->all()),
        ];
    }

    /** @return array<string, mixed> */
    public function page(Centre $centre, StaffMember $me): array
    {
        $country = Country::of($centre->country);
        $desk = app(MachineDesk::class);
        $names = $this->names();
        $waiting = MachineSay::query()->where(['state' => 'wait', 'kind' => 'result'])->orderBy('created_at')->orderBy('id')->limit(200)->get();
        $works = LabWork::query()->with(['patient' => fn ($q) => $q->withoutGlobalScope('real'), 'sample'])->whereIn('id', $waiting->pluck('work_id')->filter())->get()->keyBy('id');
        $same = $waiting->countBy(fn (MachineSay $s): string => (string) $s->work_id);
        $machines = LabMachine::query()->where('active', true)->orderBy('name')->get();
        $links = MachineLink::query()->get()->keyBy('machine_id');
        $right = [];

        foreach ($machines as $m) {
            $right[$m->id] = $desk->state($m, $desk->last($m)) === 'ready';
        }

        $rows = $waiting->map(fn (MachineSay $s): array => $this->row($s, $works->get((string) $s->work_id), $same->get((string) $s->work_id, 1), $names, $right[$s->machine_id] ?? false, $me, $country))->all();
        // Urgent first, then what can be confirmed at once, then the oldest.
        usort($rows, fn (array $a, array $b): int => [$b['urgent'], $a['hard'], $a['came']] <=> [$a['urgent'], $b['hard'], $b['came']]);

        return [
            'rows' => $rows,
            'controls' => array_values(array_filter($machines->map(function (LabMachine $m) use ($country): ?array {
                $c = $this->inbox->controls($m);

                if ($c['says'] === []) {
                    return null;
                }

                $first = MachineSay::query()->whereKey($c['says'])->orderByDesc('created_at')->orderByDesc('id')->get();

                return [
                    'machine' => $m->id, 'name' => $m->name, 'say' => $first->firstOrFail()->id, 'came' => $this->time($first->firstOrFail()->created_at, $country), 'missing' => $c['missing'], 'hard' => $c['hard'] === '' ? null : $this->reason($c['hard']), 'soft' => $c['soft'], 'outside' => $c['outside'],
                    'values' => array_map(fn (array $l): array => [...$l, 'value' => $c['values'][$l['key']] ?? ''], $m->levels),
                ];
            })->all())),
            'machines' => array_values($machines->map(function (LabMachine $m) use ($links, $right, $country): array {
                $link = $links->get($m->id);

                return ['id' => $m->id, 'name' => $m->name, 'right' => $right[$m->id], ...$this->side($link, $country)];
            })->all()),
            'numbers' => $this->numbers(), 'days' => $this->days($country), 'why' => $this->why(),
            'may' => ['take' => $me->may(Ability::TypeResults), 'setUp' => $me->may(Ability::SetUpLab)], 'days30' => $this->rules->numbersDays,
        ];
    }

    /**
     * For the page of one test: what the machine sent, also when a person typed it.
     *
     * @return array{says: list<array<string, mixed>>, from: array<string, array{machine: string, changed: bool, at: string, values: array<string, string>}>}
     */
    public function forWork(LabWork $work, StaffMember $me, Country $country): array
    {
        $names = $this->names();
        $says = MachineSay::query()->where('work_id', $work->id)->whereIn('state', ['wait', 'taken'])->orderByDesc('created_at')->orderByDesc('id')->get();
        $waits = $says->where('state', 'wait');
        $machine = $work->machine_id === null ? null : LabMachine::query()->find($work->machine_id);
        $desk = app(MachineDesk::class);
        $right = $machine !== null && $desk->state($machine, $desk->last($machine)) === 'ready';
        $work->loadMissing(['patient' => fn ($q) => $q->withoutGlobalScope('real'), 'sample']);

        return [
            'says' => array_values($waits->map(fn (MachineSay $s): array => $this->row($s, $work, $waits->count(), $names, $right, $me, $country))->all()),
            'from' => $says->where('state', 'taken')->whereNotNull('result_id')->mapWithKeys(fn (MachineSay $s): array => [(string) $s->result_id => ['machine' => $names[$s->machine_id] ?? '', 'changed' => $s->changed, 'at' => $this->time($s->created_at, $country), 'values' => array_column($s->said['rows'], 'value', 'key')]])->all(),
        ];
    }

    /** @return array<string, mixed> How one machine is set up, and what it has sent */
    public function link(LabMachine $machine, Centre $centre, bool $isInLab): array
    {
        $country = Country::of($centre->country);
        $link = $this->links->find($machine);
        $messages = MachineMessage::query()->where('machine_id', $machine->id)->orderByDesc('created_at')->orderByDesc('id')->limit(30)->get();
        $codes = $controls = [];
        $known = array_column($link->codes ?? [], 'code');

        // Codes and numbers of controls that came in, so that nobody has to copy them from paper.
        foreach ($messages as $m) {
            if ($link === null) {
                break;
            }

            foreach (MachineTalk::read($m->text(), $link->sample_at, $link->columns) as $tube) {
                foreach ($tube['values'] as $v) {
                    if ($tube['control'] || in_array($tube['sample'], array_column($link->controls, 'sample'), true)) {
                        $controls["{$tube['sample']} {$v['code']}"] = ['sample' => $tube['sample'], 'code' => $v['code'], 'unit' => $v['unit']];
                    } elseif (! in_array($v['code'], $known, true)) {
                        $codes["c{$v['code']}"] = ['code' => $v['code'], 'unit' => $v['unit']];
                    }
                }
            }
        }

        return [
            'id' => $machine->id, 'name' => $machine->name, 'active' => $machine->active, 'levels' => $machine->levels, ...$this->side($link, $country),
            'way' => $link->way ?? '', 'sampleAt' => $link->sample_at ?? '', 'columns' => (object) ($link->columns ?? []), 'plain' => implode(', ', $link->plain ?? []), 'quietHours' => $link?->quiet_hours, 'codes' => $link->codes ?? [], 'controls' => $link->controls ?? [], 'keyAt' => $link?->key_at === null ? null : $this->time($link->key_at, $country),
            'tests' => array_values(LabTest::query()->where(['machine_id' => $machine->id, 'active' => true])->orderBy('name')->get()->map(fn (LabTest $t): array => ['id' => $t->id, 'name' => $t->name, 'parts' => array_map(fn (array $p): array => ['key' => $p['key'], 'name' => $p['name'], 'unit' => $p['unit']], $t->parts ?? [])])->all()),
            'seenCodes' => array_values($codes), 'seenControls' => array_values(array_filter($controls, fn (array $c): bool => ! in_array([$c['sample'], $c['code']], array_map(fn (array $x): array => [$x['sample'], $x['code']], $link->controls ?? []), true))),
            'address' => url("/api/machines/{$centre->id}"),
            // The name of a patient can stand in a message. So only the laboratory reads it.
            'messages' => array_values($messages->take(5)->map(fn (MachineMessage $m): array => ['id' => $m->id, 'at' => $this->time($m->created_at, $country), 'size' => $m->size, 'cut' => $m->cut, 'text' => $isInLab ? mb_substr(str_replace(["\r\n", "\r"], "\n", mb_convert_encoding($m->text(), 'UTF-8', mb_check_encoding($m->text(), 'UTF-8') ? 'UTF-8' : 'ISO-8859-1')), 0, 4000) : null])->all()),
        ];
    }

    /**
     * @param  array<string, string>  $names
     * @return array<string, mixed>
     */
    private function row(MachineSay $s, ?LabWork $w, int $same, array $names, bool $right, StaffMember $me, Country $country): array
    {
        $reasons = $this->inbox->reasons($s, $w, $w === null ? 1 : $same);
        $result = $w === null || $w->result_id === null || $w->state === 'todo' ? null : LabResult::query()->find($w->result_id);

        return [
            'id' => $s->id, 'machine' => $names[$s->machine_id] ?? '', 'machineId' => $s->machine_id, 'right' => $right, 'sample' => $s->said['sample'], 'rows' => $s->said['rows'], 'came' => $this->time($s->created_at, $country), 'waits' => (int) $s->created_at->diffInMinutes(now()),
            'reasons' => array_map($this->reason(...), $reasons), 'hard' => $this->rules->isHard($reasons), 'open' => in_array('part', $reasons, true),
            'work' => $w?->id, 'version' => $w->version ?? 0, 'test' => $w->test ?? '', 'patient' => $w?->patient->name() ?? '', 'tube' => $w?->sample->tube, 'urgent' => $w->urgent ?? false,
            // Whoever typed it alone types it a second time, and must not see the first time here.
            'typed' => $result === null || $result->typed_by === $me->id ? [] : array_column($result->values, 'value', 'key'),
        ];
    }

    /** @return array{key: string, words: string, next: string, hard: bool} */
    private function reason(string $key): array
    {
        return ['key' => $key, ...$this->rules->reasons[$key]];
    }

    /** @return array{state: string, beat: ?string, lastMessage: ?string, queue: int, trouble: string} */
    private function side(?MachineLink $link, Country $country): array
    {
        return ['state' => $link === null ? 'off' : $this->links->state($link), 'beat' => $link?->beat_at === null ? null : $this->time($link->beat_at, $country), 'lastMessage' => $link?->last_at === null ? null : $this->time($link->last_at, $country), 'queue' => $link->queue ?? 0, 'trouble' => $this->rules->troubles[(string) $link?->trouble] ?? ''];
    }

    /** @return array{share: ?int, waits: int, away: int, silent: int, minutes: ?int} */
    private function numbers(): array
    {
        $since = now()->subDays($this->rules->numbersDays);
        $all = $this->results($since)->count();
        $n = MachineSay::query()->toBase()->where('kind', 'result')->selectRaw("count(*) filter (where state = 'wait') as waits, count(*) filter (where state = 'away' and done_at >= ?) as away, count(*) filter (where state = 'taken' and not changed and done_at >= ?) as clean, percentile_disc(0.5) within group (order by extract(epoch from done_at - created_at) / 60) filter (where state = 'taken' and done_at >= ?) as minutes", [$since, $since, $since])->first();
        $links = $this->active();

        return ['share' => $all === 0 ? null : (int) round(100 * (int) ($n->clean ?? 0) / $all), 'waits' => (int) ($n->waits ?? 0), 'away' => (int) ($n->away ?? 0), 'silent' => $links->filter(fn (MachineLink $l): bool => $this->links->state($l) === 'silent')->count(), 'minutes' => isset($n->minutes) ? (int) round((float) $n->minutes) : null];
    }

    /** @return array{labels: list<string>, machine: list<int>, hand: list<int>} */
    private function days(Country $country): array
    {
        $from = Carbon::now($country->timezone)->startOfDay()->subDays(self::DAYS - 1);
        $taken = MachineSay::query()->toBase()->where('done_at', '>=', $from->copy()->utc())->whereNotNull('result_id')->pluck('result_id')->flip()->all();
        $count = [];

        foreach ($this->results($from->copy()->utc())->select(['lab_results.id', 'lab_results.created_at'])->get() as $r) {
            $day = Carbon::parse((string) $r->created_at)->setTimezone($country->timezone)->toDateString();
            $kind = isset($taken[(string) $r->id]) ? 'machine' : 'hand';
            $count[$kind][$day] = ($count[$kind][$day] ?? 0) + 1;
        }

        $days = array_map(fn (int $i): Carbon => $from->copy()->addDays($i), range(0, self::DAYS - 1));
        $line = fn (string $kind): array => array_map(fn (Carbon $d): int => $count[$kind][$d->toDateString()] ?? 0, $days);

        return ['labels' => array_map(fn (Carbon $d): string => $d->format('j M'), $days), 'machine' => $line('machine'), 'hand' => $line('hand')];
    }

    /** @return list<array{name: string, value: int}> Why something went to a person, the most frequent first */
    private function why(): array
    {
        $rows = MachineSay::query()->toBase()->where('state', '<>', 'old')->where('created_at', '>=', now()->subDays($this->rules->numbersDays))->crossJoin(DB::raw('lateral jsonb_array_elements_text(reasons) as why(word)'))->groupBy('why.word')->selectRaw('why.word as word, count(*) as n')->orderByRaw('count(*) desc, why.word')->limit(6)->get();

        return array_values($rows->map(fn (object $r): array => ['name' => $this->rules->reasons[(string) $r->word]['words'] ?? (string) $r->word, 'value' => (int) $r->n])->all());
    }

    /** Results of tests whose machine is connected. */
    private function results(Carbon $since): Builder
    {
        return LabResult::query()->toBase()->where('lab_results.created_at', '>=', $since)->whereIn('lab_results.machine_id', MachineLink::query()->select('machine_id'));
    }

    /** @return Collection<int, MachineLink> */
    private function active(): Collection
    {
        return MachineLink::query()->where('state', 'on')->whereIn('machine_id', LabMachine::query()->where('active', true)->select('id'))->orderBy('created_at')->orderBy('id')->get()->toBase();
    }

    /** @return array<string, string> */
    private function names(): array
    {
        return LabMachine::query()->pluck('name', 'id')->all();
    }

    private function time(Carbon $at, Country $country): string
    {
        return $at->copy()->setTimezone($country->timezone)->format('Y-m-d H:i');
    }
}
