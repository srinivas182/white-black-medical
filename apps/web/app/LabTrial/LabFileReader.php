<?php

declare(strict_types=1);

namespace App\LabTrial;

use App\Centres\StaffMember;
use App\Finance\BankFileReader;
use App\Lab\LabSample;
use App\Lab\LabTest;
use App\Lab\ValueReader;
use App\Matching\UnknownColumns;
use App\Refusal;
use Closure;
use Illuminate\Support\Facades\DB;

/**
 * The list of results from the other system, as a table (CSV). It is read once and not kept. Names of patients are never read.
 */
final readonly class LabFileReader
{
    public function __construct(private LabTrialRules $rules, private LabTrialDesk $desk) {}

    /**
     * @param  Closure(list<string>): ?array<string, int>  $known
     * @param  array<string, string>  $names  What the person says now: a name of the other system to our test and value, a word, or "skip"
     * @return array{read: int, new: int, skipped: int, open: int}
     */
    public function read(string $file, Closure $known, array $names, StaffMember $me): array
    {
        str_contains(substr($file, 0, 2000), "\0") && ! str_starts_with($file, "\xFF\xFE") && ! str_starts_with($file, "\xFE\xFF") && throw new Refusal('This is not a table. Save it in the other system as CSV.');
        $lines = $this->lines(BankFileReader::cells(BankFileReader::letters($file)), $known);

        return DB::transaction(function () use ($lines, $names, $me): array {
            $trial = $this->desk->running() ?? throw new Refusal('Nothing runs side by side now.');
            $trial = LabTrial::query()->lockForUpdate()->findOrFail($trial->id);
            $tests = LabTest::query()->whereKey($this->desk->tests($trial))->get()->keyBy('id');
            $kept = [...$trial->names, ...array_filter($names, fn (string $to): bool => $to !== '')];
            [$ask, $found, $skipped] = [[], [], 0];

            foreach ($lines as $l) {
                if ($l['day'] !== null && $l['day'] < $trial->from_on) {
                    $skipped++;

                    continue;
                }

                $said = Compare::plain($l['test'].($l['part'] === '' ? '' : ' / '.$l['part']));
                $to = $kept["test:{$said}"] ?? $this->guess($said, $tests->all());

                if ($to === null) {
                    $ask["test:{$said}"] = ['kind' => 'test', 'said' => $said, 'example' => mb_substr($l['value'], 0, 40), 'options' => []];

                    continue;
                }

                if ($to === 'skip') {
                    $skipped++;

                    continue;
                }

                [$id, $key] = [...explode(':', $to, 2), ''];
                $test = $tests->get($id);
                $part = $test === null ? null : array_values(array_filter($test->parts ?? [], fn (array $p): bool => $p['key'] === $key))[0] ?? null;

                // Taken out of the trial, or the value has gone.
                if ($test === null || $part === null) {
                    $skipped++;

                    continue;
                }

                $value = $l['value'];

                if ($part['kind'] === 'pick') {
                    $words = array_column($part['words'], 'word');
                    $same = array_values(array_filter($words, fn (string $w): bool => Compare::plain($w) === Compare::plain($value)))[0] ?? null;
                    $mark = "word:{$key}:".Compare::plain($value);
                    $same ??= in_array($kept[$mark] ?? '', $words, true) ? $kept[$mark] : null;

                    if ($same === null) {
                        $ask[$mark] = ['kind' => 'word', 'said' => $value, 'example' => $part['name'], 'options' => $words];

                        continue;
                    }

                    $value = $same;
                } elseif ($part['kind'] === 'number') {
                    // "4.5 H" is 4.5. Everything else that is no number stays as it is, and differs.
                    $clean = preg_replace('/\s*(?:\*+|[HL]{1,2})$/', '', $value) ?? $value;
                    $value = ValueReader::number($clean) === null ? $value : str_replace([',', ' '], ['.', ''], $clean);
                }

                $found[$l['code']][$id][$key] = ['key' => $key, 'value' => mb_substr($value, 0, 500), 'unit' => mb_substr($l['unit'], 0, 20)];
            }

            $ask === [] || throw new UnknownNames(array_slice($ask, 0, 40, true));
            $kept === $trial->names || $trial->update(['names' => $kept]);
            [$read, $new, $open] = [0, 0, 0];

            foreach ($found as $code => $some) {
                foreach ($some as $id => $values) {
                    $read++;
                    ksort($values);
                    $row = $this->desk->put($trial, $tests[$id], (string) $code, array_values($values), 'file', $me);
                    $new += $row === null ? 0 : 1;
                    $open += $row?->open === true && $row->state !== 'theirs' ? 1 : 0;
                }
            }

            return ['read' => $read, 'new' => $new, 'skipped' => $skipped, 'open' => $open];
        });
    }

    /**
     * @param  list<list<string>>  $cells
     * @param  Closure(list<string>): ?array<string, int>  $known
     * @return non-empty-list<array{code: string, test: string, part: string, value: string, unit: string, day: ?string}>
     */
    private function lines(array $cells, Closure $known): array
    {
        [$at, $columns] = $this->head($cells, $known) ?? throw UnknownColumns::in($cells);
        $rows = [];

        foreach (array_slice($cells, $at + 1) as $cell) {
            $of = fn (string $key): string => isset($columns[$key]) ? str($cell[$columns[$key]] ?? '')->squish()->toString() : '';

            if ($of('code') === '' || $of('test') === '' || $of('value') === '') {
                continue;
            }

            // Somebody chose the column with names by mistake.
            (preg_match('/^(?=.*\d)[A-Za-z0-9][A-Za-z0-9 ._\/-]{1,39}$/', $of('code')) === 1 || $this->isOurs($of('code'))) || throw new Refusal('"Number on the tube" holds something that is no number of a tube. Choose the columns again.');
            $rows[] = ['code' => mb_strtoupper($of('code')), 'test' => mb_substr($of('test'), 0, 80), 'part' => mb_substr($of('part'), 0, 80), 'value' => $of('value'), 'unit' => $of('unit'), 'day' => $of('day') === '' ? null : BankFileReader::day($of('day'))];
            count($rows) > $this->rules->mostLines && throw new Refusal("This list is too long. Take at most {$this->rules->mostLines} lines at a time, for example one day.");
        }

        return $rows === [] ? throw new Refusal('There is no result in this file.') : $rows;
    }

    /**
     * @param  list<list<string>>  $cells
     * @param  Closure(list<string>): ?array<string, int>  $known
     * @return ?array{int, array<string, int>}
     */
    private function head(array $cells, Closure $known): ?array
    {
        foreach (array_slice($cells, 0, 30) as $i => $row) {
            $names = BankFileReader::names($row);
            $columns = $known($names) ?? array_filter(array_map(fn (array $c): ?int => BankFileReader::find($names, $c['names']), $this->rules->columns), is_int(...));

            if (isset($columns['code'], $columns['test'], $columns['value'])) {
                return [$i, $columns];
            }
        }

        return null;
    }

    /** Now and then one of our own numbers has letters only. */
    private function isOurs(string $code): bool
    {
        $code = mb_strtoupper($code);

        // The old number of a tube that got a new label is ours too.
        return LabSample::query()->where(fn ($q) => $q->where('code', $code)->orWhereJsonContains('old_codes', $code))->exists();
    }

    /**
     * Only when the name is exactly ours, and only one fits.
     *
     * @param  array<array-key, LabTest>  $tests
     */
    private function guess(string $said, array $tests): ?string
    {
        $fits = [];

        foreach ($tests as $t) {
            foreach ($t->parts ?? [] as $p) {
                $names = [Compare::plain("{$t->name} / {$p['name']}"), Compare::plain($p['name']), ...(count($t->parts ?? []) === 1 ? [Compare::plain($t->name)] : [])];
                in_array($said, $names, true) && $fits[] = "{$t->id}:{$p['key']}";
            }
        }

        return count($fits) === 1 ? $fits[0] : null;
    }
}
