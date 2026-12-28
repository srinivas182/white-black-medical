<?php

declare(strict_types=1);

namespace App\LabMachines;

use App\Lab\LabMachine;
use App\Lab\LabSample;
use App\Lab\LabTest;
use App\Lab\LabWork;
use App\Lab\ValueReader;
use App\Scripts\ScriptCode;
use Illuminate\Support\Collection;

/**
 * Puts a message beside our own tubes and tests. Whatever does not fit goes to a person with the reason. Nothing is guessed and nothing is converted.
 *
 * @phpstan-import-type Told from MachineTalk
 * @phpstan-import-type Tube from MachineTalk
 * @phpstan-import-type Row from MachineSay
 */
final readonly class MachineReader
{
    /** @return int How many wait for a person now */
    public function read(MachineMessage $message, MachineLink $link): int
    {
        $text = $message->text();
        $tubes = MachineTalk::read($text, $link->sample_at, $link->columns);
        $made = $tubes === [] ? [['kind' => 'result', 'work_id' => null, 'sample' => '', 'rows' => [], 'reasons' => ['unread'], 'outside' => false]] : [];

        foreach ($tubes as $tube) {
            $isControl = $tube['control'] || in_array($tube['sample'], array_column($link->controls, 'sample'), true);
            $made = [...$made, ...($isControl ? [$this->control($tube, $link)] : $this->tube($tube, $link))];
        }

        // Read a second time: what a person has decided stays decided.
        $decided = MachineSay::query()->where('message_id', $message->id)->whereIn('state', ['taken', 'away'])->get()->map(fn (MachineSay $s): string => $this->mark($s->kind, $s->work_id, $s->said))->all();
        $count = 0;

        foreach ($made as $m) {
            $said = ['sample' => $m['sample'], 'rows' => $m['rows']];

            if (in_array($this->mark($m['kind'], $m['work_id'], $said), $decided, true)) {
                continue;
            }

            $message->cut && $m['reasons'][] = 'cut';
            MachineSay::create(['machine_id' => $link->machine_id, 'message_id' => $message->id, 'kind' => $m['kind'], 'work_id' => $m['work_id'], 'said' => $said, 'reasons' => array_values(array_unique($m['reasons'])), 'outside' => $m['outside']]);
            $count++;
        }

        return $count;
    }

    /**
     * @param  Tube  $tube
     * @return array{kind: string, work_id: ?string, sample: string, rows: list<Row>, reasons: list<string>, outside: bool}
     */
    private function control(array $tube, MachineLink $link): array
    {
        $levels = array_column(LabMachine::query()->findOrFail($link->machine_id)->levels, null, 'key');
        $rows = [];
        $outside = false;

        foreach ($tube['values'] as $told) {
            $rule = array_values(array_filter($link->controls, fn (array $c): bool => $c['sample'] === $tube['sample'] && $c['code'] === $told['code']))[0] ?? null;
            $level = $rule === null ? null : ($levels[$rule['level']] ?? null);

            // A control tube is measured for everything. Only what stands on the list of this machine counts.
            if ($rule === null && in_array($tube['sample'], array_column($link->controls, 'sample'), true)) {
                continue;
            }

            $n = $this->number($told['value']);
            $why = match (true) {
                $rule === null || $level === null => 'level',
                $told['unit'] !== $rule['unit'] => 'unit',
                $n === null => 'value',
                default => $this->sign($told, $link),
            };
            $outside = $outside || ($level !== null && $n !== null && $why !== 'unit' && ($n < (float) $level['low'] || $n > (float) $level['high']));
            $rows[] = [...$told, 'key' => (string) ($level['key'] ?? ''), 'name' => (string) ($level['name'] ?? ''), 'why' => $why];
        }

        $rows = $this->once($rows);
        $reasons = array_values(array_filter(array_column($rows, 'why'), fn (string $w): bool => $w !== ''));

        return ['kind' => 'control', 'work_id' => null, 'sample' => $tube['sample'], 'rows' => $rows, 'reasons' => $rows === [] ? ['level'] : $reasons, 'outside' => $outside];
    }

    /**
     * @param  Tube  $tube
     * @return list<array{kind: string, work_id: ?string, sample: string, rows: list<Row>, reasons: list<string>, outside: bool}>
     */
    private function tube(array $tube, MachineLink $link): array
    {
        $unused = array_column(array_filter($link->codes, fn (array $c): bool => $c['test'] === ''), 'code');
        $told = array_values(array_filter($tube['values'], fn (array $t): bool => ! in_array($t['code'], $unused, true)));

        if ($told === []) {
            return [];
        }

        $code = ScriptCode::plain($tube['sample']);
        $sample = $code === '' ? null : LabSample::query()->where('code', $code)->first();

        if ($sample === null) {
            return $this->alone($tube['sample'], $told, $code !== '' && LabSample::query()->whereJsonContains('old_codes', $code)->exists() ? 'old' : 'sample');
        }

        $works = LabWork::query()->where(['sample_id' => $sample->id, 'outside' => false])->where('state', '<>', 'off')->orderBy('created_at')->orderBy('id')->get();

        if ($works->isEmpty()) {
            return $this->alone($tube['sample'], $told, $sample->state === 'here' ? 'test' : 'here');
        }

        $tests = LabTest::query()->whereIn('id', $works->pluck('test_id'))->get()->keyBy('id');
        $made = [];
        $used = [];

        foreach ($works as $work) {
            $test = $tests->get($work->test_id);
            $rows = $test === null ? [] : $this->forTest($told, $test, $link);

            if ($test === null || $rows === []) {
                continue;
            }

            $used = [...$used, ...array_column($rows, 'code')];
            $rows = $this->once($rows);
            $reasons = array_values(array_filter(array_column($rows, 'why'), fn (string $w): bool => $w !== ''));
            $test->machine_id === $link->machine_id || $reasons[] = 'other';
            array_diff(array_column($test->parts ?? [], 'key'), array_column($rows, 'key')) === [] || $reasons[] = 'part';
            $made[] = ['kind' => 'result', 'work_id' => $work->id, 'sample' => $tube['sample'], 'rows' => $rows, 'reasons' => $reasons, 'outside' => false];
        }

        $left = array_values(array_filter($told, fn (array $t): bool => ! in_array($t['code'], $used, true)));
        $known = array_column($link->codes, 'code');
        $rest = array_map(fn (array $t): array => $this->bare($t, in_array($t['code'], $known, true) ? 'test' : 'code'), $left);
        $rest === [] || $made[] = ['kind' => 'result', 'work_id' => null, 'sample' => $tube['sample'], 'rows' => $rest, 'reasons' => array_values(array_unique(array_column($rest, 'why'))), 'outside' => false];

        return $made;
    }

    /**
     * @param  list<Told>  $told
     * @return list<Row>
     */
    private function forTest(array $told, LabTest $test, MachineLink $link): array
    {
        $parts = array_column($test->parts ?? [], null, 'key');
        $rows = [];

        foreach ($told as $t) {
            foreach ($link->codes as $c) {
                if ($c['code'] !== $t['code'] || $c['test'] !== $test->id) {
                    continue;
                }

                $part = $parts[$c['part']] ?? null;
                $why = match (true) {
                    $part === null => 'code',
                    // The unit of our test was changed after somebody compared it with the machine.
                    $t['unit'] !== $c['unit'], $part['unit'] !== $c['ours'] => 'unit',
                    $part['kind'] === 'number' && $this->number($t['value']) === null, $part['kind'] === 'pick' && ! in_array($t['value'], array_column($part['words'], 'word'), true), $t['value'] === '' => 'value',
                    default => $this->sign($t, $link),
                };
                $rows[] = [...$t, 'key' => $c['part'], 'name' => (string) ($part['name'] ?? ''), 'why' => $why];
            }
        }

        return $rows;
    }

    /**
     * @param  Told  $told
     * @return Row
     */
    private function bare(array $told, string $why): array
    {
        return [...$told, 'key' => '', 'name' => '', 'why' => $why];
    }

    /**
     * Nothing of it can be put beside a test of ours.
     *
     * @param  list<Told>  $told
     * @return list<array{kind: string, work_id: ?string, sample: string, rows: list<Row>, reasons: list<string>, outside: bool}>
     */
    private function alone(string $sample, array $told, string $why): array
    {
        return [['kind' => 'result', 'work_id' => null, 'sample' => $sample, 'rows' => array_map(fn (array $t): array => $this->bare($t, $why), $told), 'reasons' => [$why], 'outside' => false]];
    }

    /**
     * The same thing twice in one message. With the same value it is one, else a person has to look.
     *
     * @param  list<Row>  $rows
     * @return list<Row>
     */
    private function once(array $rows): array
    {
        return array_values(collect($rows)->groupBy(fn (array $r): string => $r['key'] === '' ? "?{$r['code']}" : $r['key'])->map(function (Collection $same): array {
            /** @var Row $first */
            $first = $same->firstOrFail();
            $values = $same->pluck('value')->unique();

            return $values->count() === 1 ? ($same->first(fn (array $r): bool => $r['why'] !== '') ?? $first) : [...$first, 'value' => $values->implode(' / '), 'why' => 'two'];
        })->all());
    }

    /** @param  Told  $told */
    private function sign(array $told, MachineLink $link): string
    {
        return $told['flag'] === '' || in_array($told['flag'], $link->plain, true) ? '' : 'flag';
    }

    /** A machine writes a point. A comma could mean a thousand, so a person looks. */
    private function number(string $value): ?float
    {
        return str_contains($value, ',') ? null : ValueReader::number($value);
    }

    /** @param  array{sample: string, rows: list<Row>}  $said */
    private function mark(string $kind, ?string $work, array $said): string
    {
        return hash('sha256', (string) json_encode([$kind, $work, $said['sample'], array_map(fn (array $r): array => [$r['code'], $r['value']], $said['rows'])]));
    }
}
