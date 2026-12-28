<?php

declare(strict_types=1);

namespace App\LabTrial;

use App\Access\Ability;
use App\Activity\ActivityLog;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Lab\LabBench;
use App\Lab\LabPlace;
use App\Lab\LabResult;
use App\Lab\LabSample;
use App\Lab\LabTest;
use App\Lab\LabWork;
use App\Lab\ValueReader;
use App\Refusal;
use App\Updates\Updates;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The own laboratory runs beside the system of before. Each result of both is compared, each difference gets a reason,
 * and quality signs test by test. Until then the other system leads.
 *
 * @phpstan-import-type Their from Compare
 */
final readonly class LabTrialDesk
{
    public const string UPDATE = 'lab-trial';

    public function __construct(private Updates $updates, private LabTrialRules $rules, private TrialState $state, private Compare $compare, private ActivityLog $log) {}

    public function on(Centre $centre): bool
    {
        return $this->updates->has(self::UPDATE, $centre) && $this->updates->has(LabBench::UPDATE, $centre);
    }

    /** The one that runs now. */
    public function running(): ?LabTrial
    {
        return LabTrial::query()->whereNull('ended_at')->whereNull('stopped_at')->first();
    }

    /** @param  list<string>  $tests */
    public function start(string $system, string $from, array $tests, int $least, Centre $centre, StaffMember $me): LabTrial
    {
        $today = Country::of($centre->country)->today()->toDateString();
        $from < $today && throw ValidationException::withMessages(['from' => 'Choose today or a day to come.']);

        return DB::transaction(function () use ($system, $from, $tests, $least, $me): LabTrial {
            DB::select("select pg_advisory_xact_lock(hashtext('lab-trial:' || current_setting('app.centre_id', true)))");
            $this->running() === null || throw new Refusal('Two systems run side by side already. Finish that one first.');
            $found = LabTest::query()->whereKey($tests)->where('active', true)->whereNotNull('parts')->whereIn('lab_id', LabPlace::query()->where('own', true)->select('id'))->get();
            $found->count() === count($tests) || throw new Refusal('One of these tests is not ready. Write down first what its result looks like.');
            $wait = LabWork::query()->whereIn('test_id', $tests)->where('state', 'typed')->count();
            $wait === 0 || throw new Refusal($wait === 1 ? 'One result of these tests waits for a second person. Release it first.' : "{$wait} results of these tests wait for a second person. Release them first.");
            $trial = LabTrial::create(['system' => $system, 'from_on' => $from, 'to_on' => Carbon::parse($from)->addDays($this->rules->days - 1)->toDateString(), 'least' => $least, 'made_by' => $me->id]);
            $found->each(fn (LabTest $t) => LabTrialTest::create(['trial_id' => $trial->id, 'test_id' => $t->id]));
            $this->log->centre($me, 'lab.trial', ['what' => 'began two systems side by side']);

            return $trial;
        });
    }

    /**
     * What may differ. Written by the laboratory, with its source.
     *
     * @param  list<array{part: string, kind: string, amount: string}>  $limits
     */
    public function limits(string $test, array $limits, string $source, Centre $centre, StaffMember $me): void
    {
        DB::transaction(function () use ($test, $limits, $source, $me): void {
            [$trial, $found] = $this->mine($test);
            $parts = array_column($found->parts ?? [], 'kind', 'key');
            $now = $this->state->limits($found->id);

            foreach ($limits as $l) {
                ($parts[$l['part']] ?? '') === 'number' || throw new Refusal('Only a number can have an allowed difference.');
                $amount = str_replace([',', ' '], ['.', ''], $l['amount']);

                if ($l['kind'] !== 'same' && (preg_match('/^\d{1,5}(\.\d{1,4})?$/', $amount) !== 1 || (float) $amount <= 0 || ($l['kind'] === 'share' && (float) $amount > 50))) {
                    throw ValidationException::withMessages(["limits.{$l['part']}" => $l['kind'] === 'share' ? 'Type a number up to 50, for example 5.' : 'Type a number, for example 0.2.']);
                }

                $amount = $l['kind'] === 'same' ? '' : $amount;

                if (($now[$l['part']]['kind'] ?? 'same') !== $l['kind'] || ($now[$l['part']]['amount'] ?? '') !== $amount) {
                    LabTrialLimit::create(['test_id' => $found->id, 'part' => $l['part'], 'kind' => $l['kind'], 'amount' => $amount, 'source' => $source, 'made_by' => $me->id]);
                }
            }

            LabTrialRow::query()->where(['trial_id' => $trial->id, 'test_id' => $found->id])->whereNotNull('say_id')->whereNotNull('result_id')->orderBy('id')->get()->each(fn (LabTrialRow $r) => $this->look($r, $found));
            $this->log->centre($me, 'lab.trial', ['what' => "wrote down what may differ for {$found->name}"]);
        });
    }

    /**
     * Somebody typed a result in ours, and the other system leads. Called by the bench.
     */
    public function ours(LabWork $work): void
    {
        $trial = $this->state->trialOf($work->test_id);

        if ($trial === null || $trial->stopped_at !== null) {
            return;
        }

        $sample = LabSample::query()->findOrFail($work->sample_id);
        $row = $this->row($trial, (string) $sample->code, $work->test_id);
        $row->fill(['work_id' => $work->id, 'result_id' => $work->state === 'off' ? null : $work->result_id]);
        $this->look($row, LabTest::query()->findOrFail($work->test_id));
    }

    /**
     * What the other system says about one test of one tube.
     *
     * @param  array<string, string>  $typed  By the key of the value
     */
    public function say(string $row, array $typed, StaffMember $me): LabTrialRow
    {
        return DB::transaction(function () use ($row, $typed, $me): LabTrialRow {
            $found = LabTrialRow::query()->findOrFail($row);
            [$trial, $test] = $this->mine($found->test_id, $found->trial_id);
            $values = $wrong = [];

            foreach ($test->parts ?? [] as $p) {
                $said = str($typed[$p['key']] ?? '')->squish()->toString();
                $said === '' && $wrong["values.{$p['key']}"] = "Type {$p['name']}.";
                $said !== '' && $p['kind'] === 'number' && ValueReader::number($said) === null && $wrong["values.{$p['key']}"] = 'Type a number, for example 5.4 or <0.1.';
                $values[] = ['key' => $p['key'], 'value' => $p['kind'] === 'number' ? str_replace([',', ' '], ['.', ''], $said) : $said, 'unit' => ''];
            }

            $wrong === [] || throw ValidationException::withMessages($wrong);

            return $this->put($trial, $test, $found->code, $values, 'typed', $me) ?? $found;
        });
    }

    /**
     * @param  list<Their>  $values
     * @return ?LabTrialRow Null: it said the same before
     */
    public function put(LabTrial $trial, LabTest $test, string $code, array $values, string $way, StaffMember $me): ?LabTrialRow
    {
        // The other system may still know an older sticker of the same tube.
        $sample = LabSample::query()->where(fn ($q) => $q->where('code', $code)->orWhereJsonContains('old_codes', $code))->first();
        $row = $this->row($trial, $sample->code ?? $code, $test->id);
        $before = $row->say_id === null ? null : LabTrialSay::query()->findOrFail($row->say_id)->values;

        if ($before !== null && $before == $values) {
            return null;
        }

        $say = LabTrialSay::create(['trial_id' => $trial->id, 'test_id' => $test->id, 'code' => $code, 'values' => $values, 'way' => $way, 'made_by' => $me->id]);
        $work = $sample === null ? null : LabWork::query()->where(['sample_id' => $sample->id, 'test_id' => $test->id, 'state' => 'pilot'])->first();
        $row->fill(['say_id' => $say->id, ...($work === null ? [] : ['work_id' => $work->id, 'result_id' => $work->result_id])]);

        return $this->look($row, $test);
    }

    /** Why the two are different. A person looks, and puts the name under it. */
    public function answer(string $id, string $reason, string $words, bool $told, string $seen, StaffMember $me): LabTrialRow
    {
        return DB::transaction(function () use ($id, $reason, $words, $told, $seen, $me): LabTrialRow {
            $row = LabTrialRow::query()->lockForUpdate()->findOrFail($id);
            $this->mine($row->test_id, $row->trial_id);
            in_array($row->state, ['same', 'round', 'off'], true) && ! $row->care && throw new Refusal('Both systems say the same now. Nothing has to be written.');
            hash_equals(self::seen($row), $seen) || throw new Refusal('One of the two has changed since you opened it. Look at it again.');
            $this->rules->fits($reason, $row->state) || throw ValidationException::withMessages(['reason' => 'Choose what fits here.']);
            $typedBy = $row->result_id === null ? null : LabResult::query()->findOrFail($row->result_id)->typed_by;

            if ($row->care) {
                $typedBy === $me->id && ! app(LabBench::class)->isAlone($me) && throw new Refusal('You typed this result. It could change the care, so somebody else has to look.');
                mb_strlen($words) < 5 && throw ValidationException::withMessages(['words' => 'It could change the care. Write what you found.']);
                // The patient has the result of the other system.
                $reason === 'theirs' && ! $told && throw ValidationException::withMessages(['told' => 'The doctor has a wrong result. Correct it in the other system and call the doctor. Then tick this.']);
            }

            in_array($reason, ['ours', 'fixed', 'unit'], true) && mb_strlen($words) < 5 && throw ValidationException::withMessages(['words' => $reason === 'unit' ? 'Write how you calculated it.' : 'Write what is wrong, so that it can be repaired.']);
            LabTrialAnswer::create(['row_id' => $row->id, 'state' => $row->state, 'care' => $row->care, 'reason' => $reason, 'words' => $words === '' ? null : $words, 'say_id' => $row->say_id, 'result_id' => $row->result_id, 'made_by' => $me->id]);
            $row->update(['reason' => $reason, 'open' => $this->rules->reasons[$reason]['breaks']]);

            return $row;
        });
    }

    /** @return 'quality'|'doctor' What was signed */
    public function sign(string $id, string $print, string $words, Centre $centre, StaffMember $me): string
    {
        return DB::transaction(function () use ($id, $print, $words, $centre, $me): string {
            [$trial, $test] = $this->mine($id, ended: true);
            hash_equals($this->state->print($test, true), $print) || throw new Refusal('The test was changed after you opened this page. Look at it again.');
            $this->state->signed($trial, $test) && throw new Refusal('This test is signed already.');
            $quality = $this->state->last($trial, $test, 'quality');
            $doctor = $quality?->print === $print;
            $after = $trial->ended_at !== null;

            if ($doctor) {
                $me->may(Ability::SignResults) || throw new Refusal('A pathologist has to sign this test too.');
                $quality->made_by === $me->id && throw new Refusal('You signed for quality. A second person has to sign as pathologist.');
            } else {
                $why = $this->state->missing($trial, $test, Country::of($centre->country)->today()->toDateString());
                ! $after && $why !== [] && throw new Refusal(['days' => 'The two weeks are not over yet.', 'open' => 'There is still a difference without a good reason.', 'many' => 'Too few results were compared.'][$why[0]]);
                $after && mb_strlen($words) < 5 && throw ValidationException::withMessages(['words' => 'The other system is switched off. Write how you checked the change.']);
                // Whoever widens what may differ after the comparing began does not also say that all is well.
                LabTrialLimit::query()->where(['test_id' => $test->id, 'made_by' => $me->id])->where('created_at', '>', LabTrialSay::query()->where(['trial_id' => $trial->id, 'test_id' => $test->id])->min('created_at') ?? now()->addDay())->exists()
                    && throw new Refusal('You changed what may differ after the comparing began. Somebody else has to sign.');
            }

            LabTrialSign::create(['trial_id' => $trial->id, 'test_id' => $test->id, 'kind' => $doctor ? 'doctor' : 'quality', 'print' => $print, 'many' => $this->state->many($trial, $test), 'again' => $after, 'words' => $words === '' ? null : $words, 'name' => $me->name, 'made_by' => $me->id]);
            $this->log->centre($me, 'lab.trial', ['what' => ($doctor ? 'signed as pathologist for ' : 'signed for quality of ').$test->name]);

            return $doctor ? 'doctor' : 'quality';
        });
    }

    /** All tests are signed: the laboratory switches the other system off. */
    public function end(StaffMember $me): void
    {
        DB::transaction(function () use ($me): void {
            $trial = $this->locked();
            $open = LabTest::query()->whereKey($this->tests($trial))->orderBy('name')->get()->reject(fn (LabTest $t): bool => $this->state->signed($trial, $t))->pluck('name')->all();
            $open === [] || throw new Refusal('Not signed yet: '.implode(', ', $open).'.');
            $trial->update(['ended_at' => now(), 'ended_by' => $me->id]);
            $this->log->centre($me, 'lab.trial', ['what' => 'finished: our program leads for all tests']);
        });
    }

    /** What is not signed stays with the other system. A stop is no signature. */
    public function stop(string $why, StaffMember $me): void
    {
        DB::transaction(function () use ($why, $me): void {
            $this->locked()->update(['stopped_at' => now(), 'stopped_by' => $me->id, 'why' => $why]);
            $this->log->centre($me, 'lab.trial', ['what' => 'stopped two systems side by side']);
        });
    }

    /** Chosen by mistake. Only as long as nothing was compared. */
    public function leave(string $id, StaffMember $me): void
    {
        DB::transaction(function () use ($id, $me): void {
            [$trial, $test] = $this->mine($id);
            LabTrialRow::query()->where(['trial_id' => $trial->id, 'test_id' => $test->id])->exists() && throw new Refusal('Results of this test are here already. Now quality has to sign it.');
            count($this->tests($trial)) === 1 && throw new Refusal('This is the last test. Stop the whole thing instead.');
            LabTrialTest::query()->where(['trial_id' => $trial->id, 'test_id' => $test->id])->update(['open' => true]);
            $this->log->centre($me, 'lab.trial', ['what' => "took out {$test->name}"]);
        });
    }

    /** @return list<string> */
    public function tests(LabTrial $trial): array
    {
        return array_values(LabTrialTest::query()->where(['trial_id' => $trial->id, 'open' => false])->pluck('test_id')->map(fn (mixed $t): string => (string) $t)->all());
    }

    /** Changes when one of the two says something new. */
    public static function seen(LabTrialRow $row): string
    {
        return "{$row->say_id}|{$row->result_id}|{$row->state}";
    }

    /**
     * The trial of this test, locked, and the test.
     *
     * @return array{LabTrial, LabTest}
     */
    public function mine(string $test, ?string $trial = null, bool $ended = false): array
    {
        $found = LabTest::query()->findOrFail($test);
        $of = $this->state->trialOf($found->id) ?? throw new Refusal('This test does not run side by side.');
        $of = LabTrial::query()->lockForUpdate()->findOrFail($of->id);
        ($of->stopped_at !== null || ($of->ended_at !== null && ! $ended) || ($trial !== null && $trial !== $of->id)) && throw new Refusal('This is over. Nothing is compared any more.');

        return [$of, $found];
    }

    private function locked(): LabTrial
    {
        return LabTrial::query()->whereNull('ended_at')->whereNull('stopped_at')->lockForUpdate()->first() ?? throw new Refusal('Nothing runs side by side now.');
    }

    private function row(LabTrial $trial, string $code, string $test): LabTrialRow
    {
        return LabTrialRow::query()->lockForUpdate()->firstOrNew(['trial_id' => $trial->id, 'code' => $code, 'test_id' => $test]);
    }

    /** Compares what both say now. A reason of before counts only as long as nothing has changed. */
    private function look(LabTrialRow $row, LabTest $test): LabTrialRow
    {
        $say = $row->say_id === null ? null : LabTrialSay::query()->findOrFail($row->say_id);
        $result = $row->result_id === null ? null : LabResult::query()->findOrFail($row->result_id);

        if ($say !== null && $result !== null) {
            $work = LabWork::query()->findOrFail($row->work_id);
            $now = $this->compare->of($test->parts ?? [], $result->values, $say->values, $this->state->limits($test->id), app(LabBench::class)->person($work), LabSample::query()->findOrFail($work->sample_id)->taken_at ?? $work->came_at);
        } else {
            // A value that nobody may wait for has to be in the system that leads.
            $now = ['state' => $say !== null ? 'theirs' : ($result !== null ? 'ours' : 'off'), 'care' => $result?->flag() === 'call', 'offs' => []];
        }

        $new = ! $row->exists || $row->isDirty(['say_id', 'result_id']);

        if ($new || $row->state !== $now['state'] || $row->care !== $now['care']) {
            $row->reason = null;
        }

        if ($new) {
            $row->print = $this->state->print($test);
            $row->day ??= Country::here()->today()->toDateString();
        }

        $open = match (true) {
            $row->reason !== null => $this->rules->reasons[$row->reason]['breaks'],
            $now['state'] === 'off' => false,
            default => $now['care'] || in_array($now['state'], ['ours', 'theirs', 'differs'], true),
        };
        $row->fill([...$now, 'open' => $open])->save();

        return $row;
    }
}
