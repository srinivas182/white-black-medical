<?php

declare(strict_types=1);

namespace App\LocalLab;

use App\Activity\ActivityLog;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Collecting\OutsideResults;
use App\Finance\BankFileReader;
use App\Lab\LabBench;
use App\Lab\LabPlace;
use App\Lab\LabResult;
use App\Lab\LabSample;
use App\Lab\LabTest;
use App\Lab\LabWork;
use App\Lab\ValueReader;
use App\LabTrial\Compare;
use App\LabTrial\LabFileReader;
use App\LabTrial\UnknownNames;
use App\Refusal;
use App\Scripts\ScriptCode;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A file of results from another laboratory. Each result is typed by the program in the name of who reads the file, and goes the way of every result:
 * a second person compares it with the paper and releases it. What does not fit exactly is never guessed. A person looks.
 */
final readonly class OutsideReader
{
    private const int MOST = 60;

    public function __construct(private LabFileReader $table, private LabBench $bench, private OutsideResults $papers, private ActivityLog $log) {}

    /**
     * @param  Closure(list<string>): ?array<string, int>  $known
     * @param  array<string, string>  $names  What the person says now about names, words and units
     * @param  array{number: string, signed: string, day: string}  $paper
     */
    public function read(string $file, string $labId, Closure $known, array $names, array $paper, Centre $centre, StaffMember $me): OutsideFile
    {
        $lab = LabPlace::query()->where('own', false)->findOrFail($labId);
        str_contains(substr($file, 0, 2000), "\0") && ! str_starts_with($file, "\xFF\xFE") && ! str_starts_with($file, "\xFE\xFF") && throw new Refusal('This is not a table. Ask the laboratory for a list as CSV.');
        $lines = $this->table->lines(BankFileReader::cells(BankFileReader::letters($file)), $known);

        return DB::transaction(function () use ($lines, $lab, $names, $paper, $centre, $me): OutsideFile {
            DB::select('select pg_advisory_xact_lock(hashtextextended(?, 0))', ["outside-file:{$centre->id}"]);
            $tests = LabTest::query()->where('lab_id', $lab->id)->whereNotNull('parts')->get()->keyBy('id');
            $kept = OutsideNames::query()->where('lab_id', $lab->id)->first() ?? new OutsideNames(['lab_id' => $lab->id, 'names' => []]);
            $say = [...$kept->names, ...array_filter($names, fn (string $to): bool => $to !== '')];
            [$found, $look] = $this->sort($lines, $tests->all(), $say);
            $say === $kept->names || $kept->fill(['names' => $say])->save();
            [$taken, $same, $now] = [0, 0, 0];

            foreach ($found as $code => $some) {
                foreach ($some as $id => $values) {
                    $said = $this->one((string) $code, $lab, $tests[$id], $values, $paper, $centre, $me);
                    // A value that cannot wait lies here until somebody compares it. So whoever reads the file hears it at once.
                    $now += $said === 'now' ? 1 : 0;
                    in_array($said, ['taken', 'now'], true) ? $taken++ : ($said === 'same' ? $same++ : $look[] = ['code' => (string) $code, 'test' => $tests[$id]->name, 'words' => $said]);
                }
            }

            $made = OutsideFile::create(['lab_id' => $lab->id, 'body' => [...$paper, 'now' => $now, 'look' => array_slice($look, 0, self::MOST)], 'taken' => $taken, 'same' => $same, 'look' => count($look), 'made_by' => $me->id]);
            $this->log->centre($me, 'locallab.file', ['lab' => $lab->name, 'count' => (string) $taken]);

            return $made;
        });
    }

    /**
     * @param  non-empty-list<array{code: string, test: string, part: string, value: string, unit: string, day: ?string}>  $lines
     * @param  array<array-key, LabTest>  $tests
     * @param  array<string, string>  $say
     * @return array{array<string, array<string, array<string, string>>>, list<array{code: string, test: string, words: string}>}
     */
    private function sort(array $lines, array $tests, array $say): array
    {
        [$ask, $found, $look, $bad] = [[], [], [], []];

        foreach ($lines as $l) {
            $said = Compare::plain($l['test'].($l['part'] === '' ? '' : ' / '.$l['part']));
            $to = $say["test:{$said}"] ?? $this->table->guess($said, $tests);

            if ($to === null) {
                $ask["test:{$said}"] = ['kind' => 'test', 'said' => $said, 'example' => mb_substr("{$l['value']} {$l['unit']}", 0, 40), 'options' => []];

                continue;
            }

            if ($to === 'skip') {
                continue;
            }

            [$id, $key] = [...explode(':', $to, 2), ''];
            $part = array_values(array_filter(($tests[$id] ?? null)->parts ?? [], fn (array $p): bool => $p['key'] === $key))[0] ?? null;

            if ($part === null) {
                $look[] = ['code' => $l['code'], 'test' => $said, 'words' => 'This test is not described here any more. Look at Tests, Setup.'];

                continue;
            }

            $value = $l['value'];
            $stop = function (string $words) use (&$bad, $l, $id): void {
                $bad[$l['code']][$id] ??= $words;
            };

            if ($part['kind'] === 'pick') {
                $words = array_column($part['words'], 'word');
                $mark = "word:{$key}:".Compare::plain($value);
                $fits = array_values(array_filter($words, fn (string $w): bool => Compare::plain($w) === Compare::plain($value)))[0] ?? (in_array($say[$mark] ?? '', $words, true) ? $say[$mark] : null);

                if ($fits === null) {
                    $ask[$mark] = ['kind' => 'word', 'said' => $value, 'example' => $part['name'], 'options' => $words];

                    continue;
                }

                $value = $fits;
            } elseif ($part['kind'] === 'number') {
                $clean = preg_replace('/\s*(?:\*+|[HL]{1,2})$/', '', $value) ?? $value;
                ValueReader::number($clean) === null && $stop("\"{$value}\" is no number");
                $value = $clean;
                $mark = "unit:{$key}:".Compare::unit($l['unit']);

                // A number without its unit, or with another one, is the most dangerous mistake here.
                if ($part['unit'] !== '' && $l['unit'] === '') {
                    $stop("{$part['name']} has no unit in the file");
                } elseif (Compare::unit($l['unit']) !== Compare::unit($part['unit'])) {
                    if (! isset($say[$mark])) {
                        $ask[$mark] = ['kind' => 'unit', 'said' => $l['unit'], 'example' => $part['name'], 'options' => ['same', 'other']];

                        continue;
                    }

                    $say[$mark] === 'same' || $stop("{$part['name']} comes in {$l['unit']}, and here it is {$part['unit']}. We never convert");
                }
            }

            isset($found[$l['code']][$id][$key]) && $found[$l['code']][$id][$key] !== $value && $stop("{$part['name']} stands in the file twice, with two values");
            $found[$l['code']][$id][$key] = $value;
        }

        $ask === [] || throw new UnknownNames(array_slice($ask, 0, 40, true));

        foreach ($bad as $code => $some) {
            foreach ($some as $id => $words) {
                unset($found[$code][$id]);
                $look[] = ['code' => (string) $code, 'test' => $tests[$id]->name, 'words' => "{$words}. Type it from the paper."];
            }
        }

        return [$found, $look];
    }

    /**
     * @param  array<string, string>  $values
     * @param  array{number: string, signed: string, day: string}  $paper
     * @return string taken, now, same, or what a person has to do
     */
    private function one(string $code, LabPlace $lab, LabTest $test, array $values, array $paper, Centre $centre, StaffMember $me): string
    {
        $codes = array_values(array_unique([$code, ScriptCode::plain($code)]));
        $sample = LabSample::query()->where('lab_id', $lab->id)->where(fn ($q) => $q->whereIn('code', $codes)->orWhere(fn ($o) => array_map(fn (string $c) => $o->orWhereJsonContains('old_codes', $c), $codes)))->first();

        if ($sample === null) {
            return 'No tube with this number went to this laboratory. Call it.';
        }

        $work = LabWork::query()->where(['sample_id' => $sample->id, 'test_id' => $test->id, 'outside' => true])->lockForUpdate()->first();

        if ($work === null) {
            return $sample->state === 'here' ? 'Nobody ordered this test for this tube. Call the laboratory.' : 'The tube is still on the way, as we know it. Say first that the bag has arrived.';
        }

        if ($work->state === 'off') {
            return 'Somebody has read it on paper already, or the tube was refused.';
        }

        if ($work->result_id !== null && $work->state !== 'todo') {
            $before = array_column(LabResult::query()->findOrFail($work->result_id)->values, 'value', 'key');
            $now = array_map(fn (string $v): string => ValueReader::number($v) === null ? $v : str_replace([',', ' '], ['.', ''], $v), $values);
            ksort($before);
            ksort($now);

            // Something new about a result that a doctor may have read is never written over it by a file.
            return $before === $now ? 'same' : 'It stands here with another value. Is it a correction of the laboratory? Type it with the reason.';
        }

        try {
            return DB::transaction(function () use ($work, $values, $paper, $centre, $me): string {
                $done = $this->bench->type($work, $values, '', '', false, $work->version, $me);
                $this->papers->paper($done, $paper, $centre);

                return LabResult::query()->findOrFail($done->result_id)->flag() === 'call' ? 'now' : 'taken';
            });
        } catch (ValidationException $e) {
            return collect($e->errors())->flatten()->map(fn (mixed $m): string => (string) $m)->first() ?? 'It does not fit.';
        } catch (Refusal $e) {
            return $e->getMessage();
        }
    }
}
