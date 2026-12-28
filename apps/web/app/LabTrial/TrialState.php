<?php

declare(strict_types=1);

namespace App\LabTrial;

use App\Lab\LabTest;
use App\LabMachines\MachineLink;
use App\LabQuality\LabMethod;
use App\LabQuality\LabMethodVersion;

/**
 * Which system leads for a test. Until quality has signed it is the other one, and ours lets no result out.
 * This does not hang on the update switch: a result that was held back stays held back.
 */
final readonly class TrialState
{
    /** Ours is only compared: no doctor and no patient gets it from here. */
    public function holds(string $test): bool
    {
        $trial = $this->trialOf($test);

        return $trial !== null && $trial->ended_at === null && ! $this->signed($trial, LabTest::query()->findOrFail($test));
    }

    /** The newest trial of the test decides. */
    public function trialOf(string $test): ?LabTrial
    {
        $row = LabTrialTest::query()->where('test_id', $test)->where('open', false)->orderByDesc('created_at')->orderByDesc('id')->first();

        return $row === null ? null : LabTrial::query()->findOrFail($row->trial_id);
    }

    /** Quality has signed the test as it is now, and a pathologist too where the laboratory wants one. */
    public function signed(LabTrial $trial, LabTest $test): bool
    {
        $print = $this->print($test, true);

        return $this->last($trial, $test, 'quality')?->print === $print && ($test->signer !== 'pathologist' || $this->last($trial, $test, 'doctor')?->print === $print);
    }

    /** @param  'quality'|'doctor'  $kind */
    public function last(LabTrial $trial, LabTest $test, string $kind): ?LabTrialSign
    {
        return LabTrialSign::query()->where(['trial_id' => $trial->id, 'test_id' => $test->id, 'kind' => $kind])->orderByDesc('id')->first();
    }

    /**
     * Changes with every value, range, unit, machine, code of the machine and method.
     *
     * @param  bool  $all  Also who signs, and what may differ. For a signature
     */
    public function print(LabTest $test, bool $all = false): string
    {
        $codes = $test->machine_id === null ? [] : MachineLink::query()->where('machine_id', $test->machine_id)->orderBy('id')->get()->flatMap(fn (MachineLink $l): array => array_values(array_filter($l->codes, fn (array $c): bool => $c['test'] === $test->id)))->all();
        $methods = LabMethod::query()->whereJsonContains('test_ids', $test->id)->where('active', true)->pluck('id')->all();
        $versions = LabMethodVersion::query()->whereIn('method_id', $methods)->where('state', 'current')->orderBy('id')->pluck('id')->all();
        $limits = $all ? array_map(fn (array $l): array => [$l['kind'], $l['amount']], $this->limits($test->id)) : [];
        ksort($limits);

        return hash('sha256', (string) json_encode([$test->parts, $test->machine_id, $codes, $versions, $all ? $test->signer : '', $limits]));
    }

    /** @return array<string, array{kind: string, amount: string, source: string, by: string, id: int, at: string}> By the key of the value */
    public function limits(string $test): array
    {
        return LabTrialLimit::query()->whereIn('id', LabTrialLimit::query()->where('test_id', $test)->groupBy('part')->selectRaw('max(id)'))->get()
            ->mapWithKeys(fn (LabTrialLimit $l): array => [$l->part => ['kind' => $l->kind, 'amount' => $l->amount, 'source' => $l->source, 'by' => $l->made_by, 'id' => $l->id, 'at' => $l->created_at->toIso8601String()]])->all();
    }

    /** Results that count for a signature: compared with the test as it is now, and after the last repair of our program. */
    public function many(LabTrial $trial, LabTest $test): int
    {
        $rows = LabTrialRow::query()->where(['trial_id' => $trial->id, 'test_id' => $test->id]);
        $fixed = LabTrialAnswer::query()->where('reason', 'fixed')->whereIn('row_id', (clone $rows)->select('id'))->max('created_at');

        return $rows->whereNotNull('say_id')->whereNotNull('result_id')->where('open', false)->where('print', $this->print($test))->when($fixed !== null, fn ($q) => $q->where('created_at', '>', $fixed))->count();
    }

    /**
     * What is still missing before quality can sign. Empty: nothing.
     *
     * @return list<string>
     */
    public function missing(LabTrial $trial, LabTest $test, string $today): array
    {
        $open = LabTrialRow::query()->where(['trial_id' => $trial->id, 'test_id' => $test->id, 'open' => true])->count();
        $many = $this->many($trial, $test);

        return array_values(array_filter([
            $today <= $trial->to_on ? 'days' : null,
            $open > 0 ? 'open' : null,
            $many < $trial->least ? 'many' : null,
        ]));
    }
}
